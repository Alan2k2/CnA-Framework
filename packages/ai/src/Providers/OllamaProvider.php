<?php

declare(strict_types=1);

namespace CnA\Ai\Providers;

use CnA\Contracts\Ai\AIProviderInterface;
use CnA\Http\Client\HttpClient;

class OllamaProvider implements AIProviderInterface
{
    public function __construct(
        protected string $model = 'llama3.2',
        protected string $baseUrl = 'http://127.0.0.1:11434'
    ) {
    }

    public function getName(): string
    {
        return 'ollama';
    }

    public function chat(array $messages, array $options = []): array
    {
        $model = (string) ($options['model'] ?? $this->model);
        $res = HttpClient::make()
            ->timeout((int) ($options['timeout'] ?? 60))
            ->post(rtrim($this->baseUrl, '/') . '/api/chat', [
                'model' => $model,
                'messages' => $messages,
                'stream' => false,
            ]);

        if ($res->failed()) {
            throw new \RuntimeException("Ollama API error (HTTP {$res->status()}): {$res->body()}");
        }

        $data = $res->json() ?? [];
        $content = (string) ($data['message']['content'] ?? '');
        $in = (int) ($data['prompt_eval_count'] ?? 0);
        $out = (int) ($data['eval_count'] ?? 0);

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
