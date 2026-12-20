<?php

declare(strict_types=1);

namespace CnA\Security;

/**
 * Replay-Attack Protected HMAC-SHA256 Webhook Signer & Verifier.
 */
class WebhookVerifier
{
    public static function sign(string $payload, string $secret, ?int $timestamp = null): string
    {
        $ts = $timestamp ?? time();
        $sig = hash_hmac('sha256', "{$ts}.{$payload}", $secret);
        return "t={$ts},v1={$sig}";
    }

    public static function verify(string $payload, string $signatureHeader, string $secret, int $toleranceSeconds = 300, ?int $now = null): bool
    {
        $now ??= time();
        $parts = [];
        foreach (explode(',', $signatureHeader) as $segment) {
            if (str_contains($segment, '=')) {
                [$k, $v] = explode('=', trim($segment), 2);
                $parts[$k] = $v;
            }
        }

        if (!isset($parts['t'], $parts['v1']) || !ctype_digit($parts['t'])) {
            return false;
        }

        $ts = (int) $parts['t'];
        if (abs($now - $ts) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$ts}.{$payload}", $secret);
        return hash_equals($expected, $parts['v1']);
    }
}
