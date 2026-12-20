<?php

declare(strict_types=1);

namespace CnA\Http\Client;

use CnA\Security\SsrfValidator;

/**
 * Zero-dependency, SSRF-protected fluent HTTP Client with retry support and built-in test faking.
 */
class HttpClient
{
    protected array $headers = [
        'Accept' => 'application/json',
        'User-Agent' => 'CnA-Framework/3.0',
    ];
    protected int $timeout = 15;
    protected int $retries = 0;
    protected int $retryDelayMs = 150;
    protected bool $enforceSsrf = false;
    protected array $ssrfAllowlist = [];

    /** @var array<string, callable|HttpResponse|array>|null */
    protected static ?array $fakes = null;

    /** @var array<int, array{method: string, url: string, payload: mixed, headers: array}> */
    protected static array $recorded = [];

    public static function make(): static
    {
        return new static();
    }

    public static function fake(array $responses = []): void
    {
        static::$fakes = $responses;
        static::$recorded = [];
    }

    public static function clearFakes(): void
    {
        static::$fakes = null;
        static::$recorded = [];
    }

    /** @return array<int, array{method: string, url: string, payload: mixed, headers: array}> */
    public static function recorded(): array
    {
        return static::$recorded;
    }

    public function withToken(string $token, string $type = 'Bearer'): static
    {
        $clone = clone $this;
        $clone->headers['Authorization'] = "{$type} {$token}";
        return $clone;
    }

    public function withHeaders(array $headers): static
    {
        $clone = clone $this;
        $clone->headers = array_merge($clone->headers, $headers);
        return $clone;
    }

    public function timeout(int $seconds): static
    {
        $clone = clone $this;
        $clone->timeout = max(1, $seconds);
        return $clone;
    }

    public function retry(int $times, int $sleepMs = 150): static
    {
        $clone = clone $this;
        $clone->retries = max(0, $times);
        $clone->retryDelayMs = max(0, $sleepMs);
        return $clone;
    }

    public function preventSsrf(array $hostAllowlist = []): static
    {
        $clone = clone $this;
        $clone->enforceSsrf = true;
        $clone->ssrfAllowlist = $hostAllowlist;
        return $clone;
    }

    public function get(string $url, array $query = []): HttpResponse
    {
        if (!empty($query)) {
            $sep = str_contains($url, '?') ? '&' : '?';
            $url .= $sep . http_build_query($query);
        }
        return $this->send('GET', $url);
    }

    public function post(string $url, array|string $payload = []): HttpResponse
    {
        return $this->send('POST', $url, $payload);
    }

    public function put(string $url, array|string $payload = []): HttpResponse
    {
        return $this->send('PUT', $url, $payload);
    }

    public function delete(string $url, array|string $payload = []): HttpResponse
    {
        return $this->send('DELETE', $url, $payload);
    }

    public function send(string $method, string $url, array|string|null $payload = null): HttpResponse
    {
        $method = strtoupper($method);
        $pinned = null;

        // Enforce canonical lowercase http/https schemes on all outbound requests (GHSA-f6gg-rchx-xw8j)
        $parsed = parse_url($url);
        if ($parsed === false || !isset($parsed['scheme']) || !in_array($parsed['scheme'], ['http', 'https'], true)) {
            throw new \CnA\Contracts\Exceptions\SecurityException("Outbound HTTP client rejected unsafe or non-canonical URL scheme in [{$url}].");
        }

        if ($this->enforceSsrf) {
            $validator = new SsrfValidator($this->ssrfAllowlist);
            $pinned = $validator->validateAndPin($url);
        }

        if (static::$fakes !== null) {
            static::$recorded[] = [
                'method' => $method,
                'url' => $url,
                'payload' => $payload,
                'headers' => $this->headers,
            ];
            return $this->resolveFake($url, $method, $payload);
        }

        $attempt = 0;
        $lastResponse = null;

        do {
            $attempt++;
            $lastResponse = $this->executeRequest($method, $url, $payload, $pinned);
            if ($lastResponse->ok() || $attempt > $this->retries) {
                return $lastResponse;
            }
            if ($this->retryDelayMs > 0) {
                usleep($this->retryDelayMs * 1000);
            }
        } while ($attempt <= $this->retries);

        return $lastResponse;
    }

    protected function resolveFake(string $url, string $method, mixed $payload): HttpResponse
    {
        foreach (static::$fakes ?? [] as $pattern => $handler) {
            if ($pattern === '*' || $pattern === $url || str_contains($url, $pattern)) {
                if ($handler instanceof HttpResponse) {
                    return $handler;
                }
                if (is_callable($handler)) {
                    $res = $handler($url, $method, $payload, $this->headers);
                    return $res instanceof HttpResponse ? $res : new HttpResponse(200, json_encode($res));
                }
                if (is_array($handler)) {
                    return new HttpResponse(200, json_encode($handler), ['Content-Type' => 'application/json']);
                }
            }
        }
        return new HttpResponse(200, '{}', ['Content-Type' => 'application/json']);
    }

    protected function executeRequest(string $method, string $url, array|string|null $payload, ?array $pinned): HttpResponse
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('PHP cURL extension is required for outbound HTTP requests.');
        }

        $ch = curl_init($url);
        $headers = $this->headers;
        $body = null;

        if (is_array($payload) && !empty($payload)) {
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
            $headers['Content-Type'] ??= 'application/json';
        } elseif (is_string($payload)) {
            $body = $payload;
        }

        $formattedHeaders = [];
        foreach ($headers as $k => $v) {
            $formattedHeaders[] = "{$k}: {$v}";
        }

        $responseHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_FOLLOWLOCATION => !$this->enforceSsrf, // Never blindly follow redirects when SSRF protection is active
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLVERSION => defined('CURL_SSLVERSION_TLSv1_2') ? CURL_SSLVERSION_TLSv1_2 : 6,
            CURLOPT_HTTPHEADER => $formattedHeaders,
            CURLOPT_HEADERFUNCTION => function ($ch, $headerLine) use (&$responseHeaders) {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);

        if ($pinned !== null) {
            curl_setopt($ch, CURLOPT_RESOLVE, ["{$pinned['host']}:{$pinned['port']}:{$pinned['pinned_ip']}"]);
        }

        if ($body !== null && $method !== 'GET' && $method !== 'HEAD') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $rawBody = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($rawBody === false) {
            throw new \RuntimeException("HTTP request to [{$url}] failed: {$error}");
        }

        return new HttpResponse($status, (string) $rawBody, $responseHeaders);
    }
}
