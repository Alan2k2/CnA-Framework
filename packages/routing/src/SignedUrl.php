<?php

declare(strict_types=1);

namespace CnA\Routing;

use CnA\Config\Env;

/**
 * HMAC-SHA256 Signed & Temporary URL Generator and Verifier.
 */
class SignedUrl
{
    public static function sign(string $url, ?string $secret = null, ?int $expiresAt = null): string
    {
        $key = $secret ?? (string) Env::get('APP_KEY', 'cna-default-signing-key');
        $separator = str_contains($url, '?') ? '&' : '?';

        $signedUrl = $url;
        if ($expiresAt !== null) {
            $signedUrl .= "{$separator}expires={$expiresAt}";
            $separator = '&';
        }

        $signature = hash_hmac('sha256', $signedUrl, $key);
        return "{$signedUrl}{$separator}signature={$signature}";
    }

    public static function temporarySigned(string $url, int $ttlSeconds, ?string $secret = null): string
    {
        return static::sign($url, $secret, time() + $ttlSeconds);
    }

    public static function hasValidSignature(string $fullUrl, ?string $secret = null): bool
    {
        $parsed = parse_url($fullUrl);
        if ($parsed === false || empty($parsed['query'])) {
            return false;
        }

        parse_str($parsed['query'], $query);
        $signature = $query['signature'] ?? null;
        if (!is_string($signature) || $signature === '') {
            return false;
        }

        if (isset($query['expires']) && time() > (int) $query['expires']) {
            return false;
        }

        // Remove signature parameter from URL to verify exact HMAC
        $unsigned = preg_replace('/([?&])signature=[^&]*(&|$)/', '$1', $fullUrl);
        $unsigned = rtrim((string) $unsigned, '?&');

        $key = $secret ?? (string) Env::get('APP_KEY', 'cna-default-signing-key');
        $expected = hash_hmac('sha256', $unsigned, $key);

        return hash_equals($expected, $signature);
    }
}
