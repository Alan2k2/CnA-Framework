<?php

declare(strict_types=1);

namespace CnA\Ai\Providers;

use CnA\Contracts\Ai\AIProviderInterface;
use CnA\Http\Client\HttpClient;

class AnthropicProvider implements AIProviderInterface
{
    public function __construct(
        protected string $apiKey,
        protected string $model = 'claude-3-5-sonnet-latest',
        protected string $baseUrl = 'https://api.anthropic.com/v1'
    ) {
    }

    public function getName(): string
    {
        return 'anthropic';
    }

    public function chat(array $messages, array $options = []): array
    {
        $model = (string) ($options['model'] ?? $this->model);
        $system = null;
        $filtered = [];
        foreach ($messages as $m) {
            if (($m['role'] ?? '') === 'system') {
                $system = ($system ? $system . "\n" : '') . ($m['content'] ?? '');
            } else {
                $filtered[] = ['role' => $m['role'] ?? 'user', 'content' => (string) ($m['content'] ?? '')];
            }
        }

        $payload = [
            'model' => $model,
            'max_tokens' => (int) ($options['max_tokens'] ?? 1024),
            'messages' => $filtered,
        ];
        if ($system !== null) {
            $payload['system'] = $system;
        }

        $res = HttpClient::make()
            ->withHeaders([
                'x-api-key' => $this->apiKey,
                'anthropic-version' => '2023-06-01',
            ])
            ->timeout((int) ($options['timeout'] ?? 30))
            ->post(rtrim($this->baseUrl, '/') . '/messages', $payload);

        if ($res->failed()) {
            throw new \RuntimeException("Anthropic API error (HTTP {$res->status()}): {$res->body()}");
        }

        $data = $res->json() ?? [];
        $content = (string) ($data['content'][0]['text'] ?? '');
        $usage = $data['usage'] ?? [];
        $in = (int) ($usage['input_tokens'] ?? 0);
        $out = (int) ($usage['output_tokens'] ?? 0);

        return [
            'content' => $content,
            'role' => 'assistant',
            'prompt_tokens' => $in,
            'completion_tokens' => $out,
            'total_tokens' => $in + $out,
            'model' => (string) ($data['model'] ?? $model),
            'raw' => $data,
        ];
    }

    public function stream(array $messages, callable $callback, array $options = []): void
    {
        $result = $this->chat($messages, $options);
        foreach (preg_split('/(\s+)/', $result['content'], -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $chunk) {
            if ($chunk !== '') {
                $callback($chunk);
            }
        }
    }
}
