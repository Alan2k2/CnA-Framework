<?php

declare(strict_types=1);

namespace CnA\Security;

/**
 * Sliding-window Brute-Force & Credential Stuffing Guard with progressive lockouts.
 */
class BruteForceGuard
{
    /** @var array<string, array{attempts: int, first_at: int, locked_until: int}> */
    protected array $store = [];

    public function __construct(
        protected int $maxAttempts = 5,
        protected int $decaySeconds = 300,
        protected int $lockoutSeconds = 900
    ) {
    }

    public function key(string $identifier, string $ip = '0.0.0.0'): string
    {
        return hash('sha256', strtolower(trim($identifier)) . '|' . trim($ip));
    }

    public function isLockedOut(string $key, ?int $now = null): bool
    {
        $now ??= time();
        $entry = $this->store[$key] ?? null;
        if ($entry === null) {
            return false;
        }
        if ($entry['locked_until'] > $now) {
            return true;
        }
        if ($now - $entry['first_at'] > $this->decaySeconds) {
            unset($this->store[$key]);
            return false;
        }
        return false;
    }

    public function hit(string $key, ?int $now = null): int
    {
        $now ??= time();
        $entry = $this->store[$key] ?? ['attempts' => 0, 'first_at' => $now, 'locked_until' => 0];

        if ($now - $entry['first_at'] > $this->decaySeconds && $entry['locked_until'] <= $now) {
            $entry = ['attempts' => 0, 'first_at' => $now, 'locked_until' => 0];
        }

        $entry['attempts']++;
        if ($entry['attempts'] >= $this->maxAttempts) {
            // Progressive exponential backoff on repeated lockouts
            $multiplier = max(1, (int) floor($entry['attempts'] / $this->maxAttempts));
            $entry['locked_until'] = $now + ($this->lockoutSeconds * $multiplier);
        }

        $this->store[$key] = $entry;
        return $entry['attempts'];
    }

    public function clear(string $key): void
    {
        unset($this->store[$key]);
    }

    public function remainingAttempts(string $key, ?int $now = null): int
    {
        if ($this->isLockedOut($key, $now)) {
            return 0;
        }
        $attempts = $this->store[$key]['attempts'] ?? 0;
        return max(0, $this->maxAttempts - $attempts);
    }

    public function retryAfter(string $key, ?int $now = null): int
    {
        $now ??= time();
        $lockedUntil = $this->store[$key]['locked_until'] ?? 0;
        return max(0, $lockedUntil - $now);
    }
}
