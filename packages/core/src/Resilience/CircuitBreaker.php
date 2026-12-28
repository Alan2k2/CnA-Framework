<?php

declare(strict_types=1);

namespace CnA\Core\Resilience;

/**
 * Production Circuit Breaker (CLOSED -> OPEN -> HALF_OPEN) protecting downstream DBs, APIs, and LLMs
 * from cascading failures.
 */
class CircuitBreaker
{
    public const STATE_CLOSED = 'closed';
    public const STATE_OPEN = 'open';
    public const STATE_HALF_OPEN = 'half_open';

    protected string $state = self::STATE_CLOSED;
    protected int $failureCount = 0;
    protected int $successCount = 0;
    protected int $openedAt = 0;

    public function __construct(
        public readonly string $name = 'default',
        protected int $failureThreshold = 3,
        protected int $cooldownSeconds = 30,
        protected int $halfOpenSuccessThreshold = 1
    ) {
    }

    public function state(?int $now = null): string
    {
        $now ??= time();
        if ($this->state === self::STATE_OPEN && ($now - $this->openedAt) >= $this->cooldownSeconds) {
            $this->state = self::STATE_HALF_OPEN;
            $this->successCount = 0;
        }
        return $this->state;
    }

    /**
     * Execute an operation guarded by the circuit breaker, optionally returning a fallback on open/error.
     *
     * @template T
     * @param callable(): T $operation
     * @param (callable(\Throwable): T)|null $fallback
     * @return T
     */
    public function execute(callable $operation, ?callable $fallback = null, ?int $now = null): mixed
    {
        $now ??= time();
        $currentState = $this->state($now);

        if ($currentState === self::STATE_OPEN) {
            $e = new \RuntimeException("CircuitBreaker [{$this->name}] is OPEN; call rejected to prevent cascading failure.");
            if ($fallback !== null) {
                return $fallback($e);
            }
            throw $e;
        }

        try {
            $result = $operation();
            $this->recordSuccess();
            return $result;
        } catch (\Throwable $e) {
            $this->recordFailure($now);
            if ($fallback !== null) {
                return $fallback($e);
            }
            throw $e;
        }
    }

    public function recordSuccess(): void
    {
        if ($this->state === self::STATE_HALF_OPEN) {
            $this->successCount++;
            if ($this->successCount >= $this->halfOpenSuccessThreshold) {
                $this->reset();
            }
            return;
        }
        $this->failureCount = 0;
    }

    public function recordFailure(?int $now = null): void
    {
        $now ??= time();
        $this->failureCount++;
        if ($this->state === self::STATE_HALF_OPEN || $this->failureCount >= $this->failureThreshold) {
            $this->state = self::STATE_OPEN;
            $this->openedAt = $now;
        }
    }

    public function reset(): void
    {
        $this->state = self::STATE_CLOSED;
        $this->failureCount = 0;
        $this->successCount = 0;
        $this->openedAt = 0;
    }

    public function metrics(): array
    {
        return [
            'name' => $this->name,
            'state' => $this->state(),
            'failure_count' => $this->failureCount,
            'failure_threshold' => $this->failureThreshold,
            'cooldown_seconds' => $this->cooldownSeconds,
        ];
    }
}
