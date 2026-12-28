<?php

declare(strict_types=1);

namespace CnA\Ai\Routing;

use CnA\Ai\AiManager;
use CnA\Core\Resilience\CircuitBreaker;

/**
 * Multi-Provider LLM Router with per-provider Circuit Breakers, automatic failover,
 * and deterministic response caching.
 */
class AiRouter
{
    /** @var array<string, CircuitBreaker> */
    protected array $breakers = [];

    /** @var array<string, array> */
    protected array $cache = [];

    protected bool $cacheEnabled = false;

    /**
     * @param AiManager $ai
     * @param array<int, string> $fallbackChain Ordered provider priority (e.g. ['gemini', 'openai', 'anthropic', 'ollama'])
     */
    public function __construct(
        protected AiManager $ai,
        protected array $fallbackChain = ['gemini', 'openai', 'anthropic', 'ollama'],
        int $failureThreshold = 3,
        int $cooldownSeconds = 30
    ) {
        foreach ($this->fallbackChain as $name) {
            $this->breakers[$name] = new CircuitBreaker("llm:{$name}", $failureThreshold, $cooldownSeconds);
        }
    }

    public function enableCache(bool $enabled = true): static
    {
        $this->cacheEnabled = $enabled;
        return $this;
    }

    /**
     * Route a chat completion across the failover chain until a healthy provider succeeds.
     */
    public function chat(array $messages, array $options = []): array
    {
        $cacheKey = hash('sha256', json_encode([$messages, $options]));
        if ($this->cacheEnabled && isset($this->cache[$cacheKey])) {
            return array_merge($this->cache[$cacheKey], ['cached' => true]);
        }

        $errors = [];
        foreach ($this->fallbackChain as $providerName) {
            $breaker = $this->breakers[$providerName] ?? new CircuitBreaker("llm:{$providerName}");
            $this->breakers[$providerName] = $breaker;

            if ($breaker->state() === CircuitBreaker::STATE_OPEN) {
                $errors[$providerName] = 'Circuit breaker OPEN';
                continue;
            }

            try {
                $response = $breaker->execute(function () use ($providerName, $messages, $options): array {
                    return $this->ai->provider($providerName)->chat($messages, $options);
                });

                $response['routed_provider'] = $providerName;
                $response['cached'] = false;

                if ($this->cacheEnabled) {
                    $this->cache[$cacheKey] = $response;
                }
                return $response;
            } catch (\Throwable $e) {
                $errors[$providerName] = $e->getMessage();
            }
        }

        throw new \RuntimeException('All AI providers in failover chain failed: ' . json_encode($errors));
    }

    public function health(): array
    {
        $status = [];
        foreach ($this->breakers as $name => $breaker) {
            $status[$name] = $breaker->metrics();
        }
        return $status;
    }
}
