<?php

declare(strict_types=1);

namespace Tests\Feature;

use CnA\Testing\TestCase;

class V4McpAgentSseFeatureTest extends TestCase
{
    public function testMcpHttpEndpointInitializeAndToolCall(): void
    {
        $init = $this->post('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
        ]);
        $init->assertOk()
            ->assertJsonPath('jsonrpc', '2.0')
            ->assertJsonPath('result.protocolVersion', '2024-11-05')
            ->assertJsonPath('result.serverInfo.version', '4.0.0');

        $call = $this->post('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => ['name' => 'system_health', 'arguments' => []],
        ]);
        $call->assertOk()->assertSee('4.0.0');
    }

    public function testAutonomousAgentRunAndSseStreamEndpoints(): void
    {
        $agent = $this->post('/api/v1/agent/run', ['goal' => 'Check system status']);
        $agent->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonStructure(['agent', 'status', 'answer', 'steps', 'total_tokens']);

        $sse = $this->get('/api/v1/stream/health');
        $sse->assertOk()
            ->assertSee('event: telemetry')
            ->assertSee('4.0.0');
    }
}
