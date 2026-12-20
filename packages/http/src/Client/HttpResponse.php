<?php

declare(strict_types=1);

namespace CnA\Http\Client;

class HttpResponse
{
    public function __construct(
        protected int $status,
        protected string $body = '',
        protected array $headers = []
    ) {
    }

    public function status(): int
    {
        return $this->status;
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function failed(): bool
    {
        return !$this->ok();
    }

    public function body(): string
    {
        return $this->body;
    }

    public function json(?string $key = null): mixed
    {
        $decoded = json_decode($this->body, true);
        if ($key === null || !is_array($decoded)) {
            return $decoded;
        }
        foreach (explode('.', $key) as $segment) {
            if (is_array($decoded) && array_key_exists($segment, $decoded)) {
                $decoded = $decoded[$segment];
            } else {
                return null;
            }
        }
        return $decoded;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name): ?string
    {
        $lower = strtolower($name);
        foreach ($this->headers as $k => $v) {
            if (strtolower((string) $k) === $lower) {
                return is_array($v) ? implode(', ', $v) : (string) $v;
            }
        }
        return null;
    }
}
