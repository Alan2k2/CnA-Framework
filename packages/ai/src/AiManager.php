<?php

declare(strict_types=1);

namespace CnA\Ai;

use CnA\Ai\Cost\CostTracker;
use CnA\Ai\DTO\ChatMessage;
use CnA\Ai\DTO\ChatResponse;
use CnA\Ai\Providers\FakeAIProvider;
use CnA\Ai\Rag\VectorStore;
use CnA\Ai\Safety\PromptGuard;
use CnA\Ai\Tools\ToolRegistry;
use CnA\Contracts\Ai\AIProviderInterface;
use CnA\Contracts\Ai\EmbeddingProviderInterface;

class AiManager
{
    /** @var array<string, AIProviderInterface> */
    protected array $providers = [];
    protected ToolRegistry $tools;
    protected VectorStore $vectorStore;
    protected CostTracker $costTracker;

    public function __construct(
        protected array $config = [],
        protected string $default = 'fake'
    ) {
        $this->tools = new ToolRegistry();
        $this->vectorStore = new VectorStore();
        $this->costTracker = new CostTracker($config['allowed_models'] ?? []);
    }

    public function provider(?string $name = null): AIProviderInterface
    {
        $name = $name ?? $this->default;
        if (!isset($this->providers[$name])) {
            $this->providers[$name] = $this->createProvider($name);
        }
        return $this->providers[$name];
    }

    public function chat(array $messages, array $options = [], ?string $tenantId = null): ChatResponse
    {
        // Sanitize messages
        $sanitizedMessages = [];
        foreach ($messages as $msg) {
            if ($msg instanceof ChatMessage) {
                $sanitizedMessages[] = [
                    'role' => $msg->role,
                    'content' => PromptGuard::sanitizePrompt($msg->content),
                ];
            } elseif (is_array($msg)) {
                $sanitizedMessages[] = [
                    'role' => $msg['role'] ?? 'user',
                    'content' => PromptGuard::sanitizePrompt($msg['content'] ?? ''),
                ];
            }
        }

        $provider = $this->provider();
        $raw = $provider->chat($sanitizedMessages, $options);

        $response = new ChatResponse(
            $raw['content'] ?? '',
            $raw['role'] ?? 'assistant',
            $raw['prompt_tokens'] ?? 0,
            $raw['completion_tokens'] ?? 0,
            $raw['total_tokens'] ?? 0,
            $raw['model'] ?? null,
            $raw
        );

        if ($tenantId !== null) {
            $this->costTracker->recordUsage($tenantId, $response->model ?? 'default', $response->totalTokens);
        }

        return $response;
    }

    /**
     * Request structured JSON output from the active AI provider and decode it cleanly.
     *
     * @return array<string, mixed>
     */
    public function structured(array $messages, array $options = [], ?string $tenantId = null): array
    {
        $options['response_format'] ??= ['type' => 'json_object'];
        $response = $this->chat($messages, $options, $tenantId);
        $raw = trim($response->content);

        // Strip optional markdown JSON fences
        if (str_starts_with($raw, '```')) {
            $raw = preg_replace('/^```(?:json)?\s*|\s*```$/s', '', $raw);
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('AI provider did not return valid JSON for structured() call.');
        }

        return $decoded;
    }

    public function tools(): ToolRegistry
    {
        return $this->tools;
    }

    public function vectorStore(): VectorStore
    {
        return $this->vectorStore;
    }

    public function costTracker(): CostTracker
    {
        return $this->costTracker;
    }

    protected function createProvider(string $name): AIProviderInterface
    {
        $providersCfg = $this->config['providers'] ?? [];
        $cfg = $providersCfg[$name] ?? [];

        return match ($name) {
            'openai' => new \CnA\Ai\Providers\OpenAiProvider(
                (string) ($cfg['api_key'] ?? ''),
                (string) ($cfg['model'] ?? 'gpt-4o-mini'),
                (string) ($cfg['base_url'] ?? 'https://api.openai.com/v1')
            ),
            'anthropic' => new \CnA\Ai\Providers\AnthropicProvider(
                (string) ($cfg['api_key'] ?? ''),
                (string) ($cfg['model'] ?? 'claude-3-5-sonnet-latest'),
                (string) ($cfg['base_url'] ?? 'https://api.anthropic.com/v1')
            ),
            'gemini' => new \CnA\Ai\Providers\GeminiProvider(
                (string) ($cfg['api_key'] ?? ''),
                (string) ($cfg['model'] ?? 'gemini-2.5-flash'),
                (string) ($cfg['base_url'] ?? 'https://generativelanguage.googleapis.com/v1beta')
            ),
            'ollama' => new \CnA\Ai\Providers\OllamaProvider(
                (string) ($cfg['model'] ?? 'llama3.2'),
                (string) ($cfg['base_url'] ?? 'http://127.0.0.1:11434')
            ),
            default => new FakeAIProvider(),
        };
    }
}

