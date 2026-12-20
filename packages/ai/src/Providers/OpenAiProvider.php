<?php

declare(strict_types=1);

namespace CnA\Ai\Providers;

use CnA\Contracts\Ai\AIProviderInterface;
use CnA\Http\Client\HttpClient;

class OpenAiProvider implements AIProviderInterface
{
    public function __construct(
        protected string $apiKey,
        protected string $model = 'gpt-4o-mini',
        protected string $baseUrl = 'https://api.openai.com/v1'
    ) {
    }

    public function getName(): string
    {
        return 'openai';
    }

    public function chat(array $messages, array $options = []): array
    {
        $model = (string) ($options['model'] ?? $this->model);
        $payload = [
            'model' => $model,
            'messages' => $messages,
        ];
        if (isset($options['temperature'])) {
            $payload['temperature'] = (float) $options['temperature'];
        }
        if (isset($options['response_format'])) {
            $payload['response_format'] = $options['response_format'];
        }

        $res = HttpClient::make()
            ->withToken($this->apiKey)
            ->timeout((int) ($options['timeout'] ?? 30))
            ->post(rtrim($this->baseUrl, '/') . '/chat/completions', $payload);

        if ($res->failed()) {
            throw new \RuntimeException("OpenAI API error (HTTP {$res->status()}): {$res->body()}");
        }

        $data = $res->json() ?? [];
        $content = (string) ($data['choices'][0]['message']['content'] ?? '');
        $usage = $data['usage'] ?? [];

        return [
            'content' => $content,
            'role' => 'assistant',
            'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($usage['completion_tokens'] ?? 0),
            'total_tokens' => (int) ($usage['total_tokens'] ?? 0),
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
