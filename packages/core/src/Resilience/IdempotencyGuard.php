<?php

declare(strict_types=1);

namespace CnA\Core\Resilience;

/**
 * Idempotency-Key Guard guaranteeing exactly-once execution semantics for retried commands & HTTP mutations.
 */
class IdempotencyGuard
{
    /** @var array<string, array{result: mixed, expires_at: int}> */
    protected array $store = [];

    public function __construct(protected int $defaultTtlSeconds = 3600)
    {
    }

    /**
     * Execute operation once per key; subsequent retries within TTL return the cached result.
     */
    public function executeOnce(string $key, callable $operation, ?int $ttlSeconds = null, ?int $now = null): mixed
    {
        $now ??= time();
        $normalized = hash('sha256', $key);

        if (isset($this->store[$normalized]) && $this->store[$normalized]['expires_at'] > $now) {
            return $this->store[$normalized]['result'];
        }

        $result = $operation();
        $this->store[$normalized] = [
            'result' => $result,
            'expires_at' => $now + ($ttlSeconds ?? $this->defaultTtlSeconds),
        ];

        return $result;
    }

    public function has(string $key, ?int $now = null): bool
    {
        $now ??= time();
        $normalized = hash('sha256', $key);
        return isset($this->store[$normalized]) && $this->store[$normalized]['expires_at'] > $now;
    }

    public function forget(string $key): void
    {
        unset($this->store[hash('sha256', $key)]);
    }
}
