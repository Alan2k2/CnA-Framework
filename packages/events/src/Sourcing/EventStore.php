<?php

declare(strict_types=1);

namespace CnA\Events\Sourcing;

/**
 * Append-only Domain Event Store with optimistic concurrency versioning, aggregate replay,
 * and Transactional Outbox delivery tracking.
 */
class EventStore
{
    /** @var array<string, array<int, array<string, mixed>>> */
    protected array $streams = [];

    /** @var array<int, array<string, mixed>> */
    protected array $outbox = [];

    /**
     * Append a domain event to an aggregate stream and enqueue it in the transactional outbox.
     */
    public function append(string $aggregateId, string $eventType, array $payload, ?int $expectedVersion = null): array
    {
        $stream = $this->streams[$aggregateId] ?? [];
        $currentVersion = count($stream);

        if ($expectedVersion !== null && $expectedVersion !== $currentVersion) {
            throw new \RuntimeException(
                "Optimistic concurrency conflict on stream [{$aggregateId}]: expected version {$expectedVersion}, got {$currentVersion}."
            );
        }

        $record = [
            'event_id' => bin2hex(random_bytes(12)),
            'aggregate_id' => $aggregateId,
            'version' => $currentVersion + 1,
            'type' => $eventType,
            'payload' => $payload,
            'occurred_at' => gmdate('c'),
        ];

        $this->streams[$aggregateId][] = $record;
        $this->outbox[] = [
            'id' => count($this->outbox) + 1,
            'event' => $record,
            'dispatched' => false,
            'dispatched_at' => null,
        ];

        return $record;
    }

    /** @return array<int, array<string, mixed>> */
    public function getStream(string $aggregateId, int $fromVersion = 0): array
    {
        $events = $this->streams[$aggregateId] ?? [];
        return array_values(array_filter($events, fn($e) => $e['version'] > $fromVersion));
    }

    /**
     * Replay an aggregate's entire event stream through a reducer to reconstruct current state.
     */
    public function replay(string $aggregateId, callable $reducer, array $initialState = []): array
    {
        $state = $initialState;
        foreach ($this->getStream($aggregateId) as $event) {
            $state = $reducer($state, $event);
        }
        return $state;
    }

    /**
     * Dispatch all pending outbox events (at-least-once delivery guarantee).
     */
    public function flushOutbox(callable $publisher): int
    {
        $published = 0;
        foreach ($this->outbox as &$item) {
            if ($item['dispatched']) {
                continue;
            }
            $publisher($item['event']);
            $item['dispatched'] = true;
            $item['dispatched_at'] = gmdate('c');
            $published++;
        }
        return $published;
    }

    public function pendingOutboxCount(): int
    {
        return count(array_filter($this->outbox, fn($i) => !$i['dispatched']));
    }
}
