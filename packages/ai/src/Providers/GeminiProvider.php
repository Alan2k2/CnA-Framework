<?php

declare(strict_types=1);

namespace CnA\Ai\Providers;

use CnA\Contracts\Ai\AIProviderInterface;
use CnA\Http\Client\HttpClient;

class GeminiProvider implements AIProviderInterface
{
    public function __construct(
        protected string $apiKey,
        protected string $model = 'gemini-2.5-flash',
        protected string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta'
    ) {
    }

    public function getName(): string
    {
        return 'gemini';
    }

    public function chat(array $messages, array $options = []): array
    {
        $model = (string) ($options['model'] ?? $this->model);
        $contents = [];
        foreach ($messages as $m) {
            $role = ($m['role'] ?? 'user') === 'assistant' ? 'model' : 'user';
            $contents[] = [
                'role' => $role,
                'parts' => [['text' => (string) ($m['content'] ?? '')]],
            ];
        }

        $url = rtrim($this->baseUrl, '/') . "/models/{$model}:generateContent?key=" . urlencode($this->apiKey);
        $res = HttpClient::make()
            ->timeout((int) ($options['timeout'] ?? 30))
            ->post($url, ['contents' => $contents]);

        if ($res->failed()) {
            throw new \RuntimeException("Gemini API error (HTTP {$res->status()}): {$res->body()}");
        }

        $data = $res->json() ?? [];
        $content = (string) ($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
        $meta = $data['usageMetadata'] ?? [];
        $prompt = (int) ($meta['promptTokenCount'] ?? 0);
        $completion = (int) ($meta['candidatesTokenCount'] ?? 0);

        return [
            'content' => $content,
            'role' => 'assistant',
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'total_tokens' => (int) ($meta['totalTokenCount'] ?? ($prompt + $completion)),
            'model' => $model,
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
