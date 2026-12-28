<?php

declare(strict_types=1);

namespace CnA\Ai\Agents;

use CnA\Ai\AiManager;
use CnA\Ai\Attributes\AiTool;
use CnA\Ai\Safety\PromptGuard;

/**
 * Autonomous Multi-Step AI Agent Runtime (ReAct: Reason -> Tool Call -> Observe -> Final Answer).
 * Features PHP 8.4 #[AiTool] auto-discovery, JSON Schema reflection, max-step & token budgets,
 * tool sandboxing, PromptGuard protection, and full step-by-step trace logs.
 */
class AgentRunner
{
    /** @var array<string, array{description: string, schema: array, handler: callable}> */
    protected array $tools = [];

    protected int $maxSteps = 6;
    protected int $maxTokens = 8000;
    protected ?string $provider = null;

    public function __construct(
        public readonly string $name = 'CnA Autonomous Agent',
        protected ?AiManager $ai = null,
        protected string $systemPrompt = 'You are an autonomous enterprise AI agent. Use registered tools when needed.'
    ) {
        $this->ai = $ai ?? new AiManager();
    }

    public function withProvider(string $provider): static
    {
        $this->provider = $provider;
        return $this;
    }

    public function withBudgets(int $maxSteps = 6, int $maxTokens = 8000): static
    {
        $this->maxSteps = max(1, min(20, $maxSteps));
        $this->maxTokens = max(100, $maxTokens);
        return $this;
    }

    public function registerTool(string $name, string $description, array $inputSchema, callable $handler): static
    {
        $this->tools[$name] = [
            'description' => $description,
            'schema' => $inputSchema,
            'handler' => $handler,
        ];
        return $this;
    }

    /**
     * Auto-discover all methods annotated with #[AiTool] on a PHP object and generate JSON Schemas.
     */
    public function registerToolset(object $toolset): static
    {
        $ref = new \ReflectionObject($toolset);
        foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(AiTool::class) as $attr) {
                /** @var AiTool $meta */
                $meta = $attr->newInstance();
                $properties = [];
                $required = [];

                foreach ($method->getParameters() as $param) {
                    $type = $param->getType();
                    $jsonType = 'string';
                    if ($type instanceof \ReflectionNamedType) {
                        $jsonType = match ($type->getName()) {
                            'int' => 'integer',
                            'float' => 'number',
                            'bool' => 'boolean',
                            'array' => 'array',
                            default => 'string',
                        };
                    }
                    $properties[$param->getName()] = ['type' => $jsonType];
                    if (!$param->isOptional()) {
                        $required[] = $param->getName();
                    }
                }

                $schema = [
                    'type' => 'object',
                    'properties' => $properties,
                    'required' => $required,
                ];

                $this->registerTool($meta->name, $meta->description, $schema, function (array $args) use ($toolset, $method): mixed {
                    $ordered = [];
                    foreach ($method->getParameters() as $param) {
                        $pName = $param->getName();
                        if (array_key_exists($pName, $args)) {
                            $ordered[] = $args[$pName];
                        } elseif ($param->isDefaultValueAvailable()) {
                            $ordered[] = $param->getDefaultValue();
                        } else {
                            throw new \InvalidArgumentException("Missing required tool argument [{$pName}].");
                        }
                    }
                    return $method->invokeArgs($toolset, $ordered);
                });
            }
        }
        return $this;
    }

    public function getToolsSchema(): array
    {
        $list = [];
        foreach ($this->tools as $name => $def) {
            $list[] = [
                'name' => $name,
                'description' => $def['description'],
                'inputSchema' => $def['schema'],
            ];
        }
        return $list;
    }

    /**
     * Execute the multi-step ReAct loop until the agent produces a final answer or reaches step/token budget.
     *
     * Protocol: If the LLM responds with JSON `{"tool":"name","args":{...}}`, the runtime executes
     * the sandboxed tool, appends the observation, and continues reasoning.
     */
    public function run(string $goal, ?string $tenantId = null): array
    {
        if (PromptGuard::checkPromptInjection($goal)) {
            return [
                'agent' => $this->name,
                'status' => 'blocked',
                'answer' => 'Goal rejected by PromptGuard safety filter.',
                'steps' => [],
                'total_tokens' => 0,
            ];
        }

        $safeGoal = PromptGuard::redactSecrets($goal);
        $toolManifest = json_encode($this->getToolsSchema(), JSON_UNESCAPED_SLASHES);

        $messages = [
            [
                'role' => 'system',
                'content' => $this->systemPrompt . "\nAvailable tools (JSON Schema): {$toolManifest}\n"
                    . 'To call a tool, reply ONLY with JSON: {"tool":"<name>","args":{...}}. Otherwise reply with your final answer.',
            ],
            ['role' => 'user', 'content' => $safeGoal],
        ];

        $trace = [];
        $totalTokens = 0;
        $provider = $this->ai->provider($this->provider);

        for ($step = 1; $step <= $this->maxSteps; $step++) {
            $t0 = microtime(true);
            $raw = $provider->chat($messages);
            $durationMs = round((microtime(true) - $t0) * 1000, 2);

            $content = trim((string) ($raw['content'] ?? ''));
            $stepTokens = (int) ($raw['total_tokens'] ?? 0);
            $totalTokens += $stepTokens;

            $decoded = json_decode($content, true);
            if (is_array($decoded) && isset($decoded['tool']) && is_string($decoded['tool'])) {
                $toolName = $decoded['tool'];
                $toolArgs = is_array($decoded['args'] ?? null) ? $decoded['args'] : [];

                if (!isset($this->tools[$toolName])) {
                    $observation = ['error' => "Tool [{$toolName}] is not permitted or does not exist."];
                } else {
                    try {
                        $observation = ($this->tools[$toolName]['handler'])($toolArgs);
                    } catch (\Throwable $e) {
                        $observation = ['error' => $e->getMessage()];
                    }
                }

                $trace[] = [
                    'step' => $step,
                    'type' => 'tool_call',
                    'tool' => $toolName,
                    'args' => $toolArgs,
                    'observation' => $observation,
                    'tokens' => $stepTokens,
                    'duration_ms' => $durationMs,
                ];

                $messages[] = ['role' => 'assistant', 'content' => $content];
                $messages[] = ['role' => 'user', 'content' => 'Tool observation: ' . json_encode($observation)];

                if ($totalTokens >= $this->maxTokens) {
                    return [
                        'agent' => $this->name,
                        'status' => 'budget_exceeded',
                        'answer' => 'Stopped: token budget reached.',
                        'steps' => $trace,
                        'total_tokens' => $totalTokens,
                    ];
                }
                continue;
            }

            $trace[] = [
                'step' => $step,
                'type' => 'final_answer',
                'tokens' => $stepTokens,
                'duration_ms' => $durationMs,
            ];

            if ($tenantId !== null) {
                $this->ai->costTracker()->recordUsage($tenantId, (string) ($raw['model'] ?? 'default'), $totalTokens);
            }

            return [
                'agent' => $this->name,
                'status' => 'completed',
                'answer' => $content,
                'steps' => $trace,
                'total_tokens' => $totalTokens,
            ];
        }

        return [
            'agent' => $this->name,
            'status' => 'max_steps_reached',
            'answer' => 'Stopped: maximum reasoning steps reached.',
            'steps' => $trace,
            'total_tokens' => $totalTokens,
        ];
    }
}
