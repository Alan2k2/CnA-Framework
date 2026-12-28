<?php

declare(strict_types=1);

namespace Tests\Unit;

use CnA\Ai\Agents\AgentRunner;
use CnA\Ai\AiManager;
use CnA\Ai\Attributes\AiTool;
use CnA\Ai\Eval\AiEvaluator;
use CnA\Ai\Mcp\McpServer;
use CnA\Ai\Providers\FakeAIProvider;
use CnA\Ai\Rag\SqliteVectorStore;
use CnA\Ai\Rag\TextChunker;
use CnA\Ai\Routing\AiRouter;
use CnA\Core\Application;
use CnA\Core\Cqrs\CommandBus;
use CnA\Core\Cqrs\QueryBus;
use CnA\Core\Resilience\CircuitBreaker;
use CnA\Core\Resilience\IdempotencyGuard;
use CnA\Events\Sourcing\EventStore;
use CnA\Http\SseResponse;
use CnA\Testing\TestCase;

class V4InfrastructureAndAiTest extends TestCase
{
    public function testVersionIsFourZeroZero(): void
    {
        $this->assertEquals('4.0.0', Application::VERSION);
    }

    public function testCircuitBreakerStateTransitionsAndFallback(): void
    {
        $cb = new CircuitBreaker('payments', 2, 30, 1);
        $this->assertEquals(CircuitBreaker::STATE_CLOSED, $cb->state(1000));

        // 2 failures trip circuit to OPEN
        $res1 = $cb->execute(fn() => throw new \RuntimeException('down'), fn() => 'fallback-1', 1001);
        $res2 = $cb->execute(fn() => throw new \RuntimeException('down'), fn() => 'fallback-2', 1002);
        $this->assertEquals('fallback-1', $res1);
        $this->assertEquals('fallback-2', $res2);
        $this->assertEquals(CircuitBreaker::STATE_OPEN, $cb->state(1010));

        // After 30s cooldown -> HALF_OPEN -> success closes circuit
        $this->assertEquals(CircuitBreaker::STATE_HALF_OPEN, $cb->state(1035));
        $ok = $cb->execute(fn() => 'recovered', null, 1035);
        $this->assertEquals('recovered', $ok);
        $this->assertEquals(CircuitBreaker::STATE_CLOSED, $cb->state(1036));
    }

    public function testCqrsCommandQueryBusAndIdempotency(): void
    {
        $cmdBus = new CommandBus();
        $executions = 0;
        $cmd = new class('ord_1', 500) {
            public function __construct(public string $id, public int $amount) {}
        };
        $cmdBus->register(get_class($cmd), function ($c) use (&$executions) {
            $executions++;
            return ['charged' => $c->id, 'amount' => $c->amount, 'run' => $executions];
        });

        $r1 = $cmdBus->dispatch($cmd, 'idem-key-123');
        $r2 = $cmdBus->dispatch($cmd, 'idem-key-123');
        $this->assertEquals(1, $executions, 'Idempotent retry must execute handler exactly once');
        $this->assertEquals($r1, $r2);

        $queryBus = new QueryBus();
        $q = new class(42) {
            public function __construct(public int $userId) {}
        };
        $queryBus->register(get_class($q), fn($query) => ['user_id' => $query->userId, 'tier' => 'enterprise']);
        $qr = $queryBus->ask($q);
        $this->assertEquals('enterprise', $qr['tier']);
    }

    public function testEventStoreReplayOptimisticLockingAndOutbox(): void
    {
        $store = new EventStore();
        $store->append('acct-1', 'AccountOpened', ['balance' => 100], 0);
        $store->append('acct-1', 'MoneyDeposited', ['amount' => 50], 1);
        $store->append('acct-1', 'MoneyWithdrawn', ['amount' => 30], 2);

        // Optimistic concurrency conflict check
        $conflict = false;
        try {
            $store->append('acct-1', 'MoneyDeposited', ['amount' => 10], 1);
        } catch (\RuntimeException) {
            $conflict = true;
        }
        $this->assertTrue($conflict, 'EventStore must enforce optimistic concurrency versioning');

        $state = $store->replay('acct-1', function (array $s, array $ev): array {
            return match ($ev['type']) {
                'AccountOpened' => ['balance' => $ev['payload']['balance']],
                'MoneyDeposited' => ['balance' => $s['balance'] + $ev['payload']['amount']],
                'MoneyWithdrawn' => ['balance' => $s['balance'] - $ev['payload']['amount']],
                default => $s,
            };
        });
        $this->assertEquals(120, $state['balance']);

        $this->assertEquals(3, $store->pendingOutboxCount());
        $dispatched = [];
        $count = $store->flushOutbox(function ($ev) use (&$dispatched) {
            $dispatched[] = $ev['type'];
        });
        $this->assertEquals(3, $count);
        $this->assertEquals(0, $store->pendingOutboxCount());
    }

    public function testAgentRunnerAttributeToolsAndReactMultiStepLoop(): void
    {
        $ai = new AiManager();
        /** @var FakeAIProvider $fake */
        $fake = $ai->provider('fake');
        $fake->setCannedResponses([
            '{"tool":"multiply_numbers","args":{"a":7,"b":6}}',
            'The product of 7 and 6 is 42.',
        ]);

        $toolset = new class {
            #[AiTool('multiply_numbers', 'Multiply two integers')]
            public function multiply(int $a, int $b): array
            {
                return ['product' => $a * $b];
            }
        };

        $agent = (new AgentRunner('MathAgent', $ai))->registerToolset($toolset);
        $schemas = $agent->getToolsSchema();
        $this->assertCount(1, $schemas);
        $this->assertEquals('multiply_numbers', $schemas[0]['name']);

        $res = $agent->run('What is 7 * 6?');
        $this->assertEquals('completed', $res['status']);
        $this->assertEquals('The product of 7 and 6 is 42.', $res['answer']);
        $this->assertCount(2, $res['steps']);
        $this->assertEquals('tool_call', $res['steps'][0]['type']);
        $this->assertEquals(42, $res['steps'][0]['observation']['product']);
    }

    public function testMcpServerJsonRpcProtocol(): void
    {
        $mcp = new McpServer('cna-test-mcp', '4.0.0');
        $mcp->registerTool('echo_text', 'Echo input', ['type' => 'object'], fn($args) => ['echo' => $args['text'] ?? '']);
        $mcp->registerResource('cna://status', 'Status', 'System status', fn() => ['ok' => true]);

        $init = $mcp->handleRequest(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize']);
        $this->assertEquals('2024-11-05', $init['result']['protocolVersion']);

        $list = $mcp->handleRequest(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']);
        $this->assertCount(1, $list['result']['tools']);

        $call = $mcp->handleRequest(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'echo_text', 'arguments' => ['text' => 'hello']]]);
        $this->assertTrue(str_contains($call['result']['content'][0]['text'], 'hello'));

        $read = $mcp->handleRequest(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'resources/read', 'params' => ['uri' => 'cna://status']]);
        $this->assertTrue(str_contains($read['result']['contents'][0]['text'], '"ok": true'));
    }

    public function testAiRouterFailoverAndResponseCache(): void
    {
        $ai = new AiManager([], 'fake');
        $router = (new AiRouter($ai, ['fake'], 2, 30))->enableCache(true);

        $r1 = $router->chat([['role' => 'user', 'content' => 'Hello']]);
        $this->assertEquals('fake', $r1['routed_provider']);
        $this->assertFalse($r1['cached']);

        $r2 = $router->chat([['role' => 'user', 'content' => 'Hello']]);
        $this->assertTrue($r2['cached']);
    }

    public function testTextChunkerSqliteVectorStoreAndAiEvaluator(): void
    {
        $chunks = TextChunker::chunk(str_repeat('CnA Framework distributed architecture. ', 20), 120, 20);
        $this->assertTrue(count($chunks) > 2);

        $store = new SqliteVectorStore(':memory:');
        $store->upsert('doc1', 'CnA Framework uses AES-256-GCM encryption and WAF security', [1.0, 0.0, 0.0], ['topic' => 'security']);
        $store->upsert('doc2', 'Vite 6 handles frontend HMR and production bundles', [0.0, 1.0, 0.0], ['topic' => 'frontend']);
        $this->assertEquals(2, $store->count());

        $hits = $store->search([0.98, 0.05, 0.0], 1, 'encryption security', ['topic' => 'security']);
        $this->assertCount(1, $hits);
        $this->assertEquals('doc1', $hits[0]['id']);

        $redTeam = AiEvaluator::runSecurityRedTeam();
        $this->assertTrue($redTeam['passed']);
        $this->assertEquals(100.0, $redTeam['block_rate']);

        $sse = new SseResponse([['id' => '1', 'event' => 'token', 'data' => ['text' => 'hello']]]);
        $this->assertTrue(str_contains($sse->getBody(), "event: token\n"));
        $this->assertTrue(str_contains($sse->getBody(), '"text":"hello"'));
    }
}
