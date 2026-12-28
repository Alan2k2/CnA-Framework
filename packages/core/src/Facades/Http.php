<?php

declare(strict_types=1);

namespace CnA\Core\Facades;

use CnA\Http\Client\HttpClient;
use CnA\Http\Client\HttpResponse;

/**
 * Laravel-style Http Facade wrapping CnA's SSRF-protected fluent HttpClient.
 */
class Http
{
    public static function fake(array $responses = []): void
    {
        HttpClient::fake($responses);
    }

    public static function clearFakes(): void
    {
        HttpClient::clearFakes();
    }

    public static function withToken(string $token, string $type = 'Bearer'): HttpClient
    {
        return HttpClient::make()->withToken($token, $type);
    }

    public static function withHeaders(array $headers): HttpClient
    {
        return HttpClient::make()->withHeaders($headers);
    }

    public static function preventSsrf(array $allowlist = []): HttpClient
    {
        return HttpClient::make()->preventSsrf($allowlist);
    }

    public static function retry(int $times, int $sleepMs = 150): HttpClient
    {
        return HttpClient::make()->retry($times, $sleepMs);
    }

    public static function get(string $url, array $query = []): HttpResponse
    {
        return HttpClient::make()->get($url, $query);
    }

    public static function post(string $url, array|string $payload = []): HttpResponse
    {
        return HttpClient::make()->post($url, $payload);
    }
}
