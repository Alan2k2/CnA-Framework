<?php

declare(strict_types=1);

namespace CnA\Http;

/**
 * Native Server-Sent Events (SSE) Response for real-time AI token streaming, live logs, and push telemetry.
 */
class SseResponse extends Response
{
    /**
     * @param array<int, array{event?: string, data: mixed, id?: string, retry?: int}> $events
     */
    public function __construct(array $events = [], int $status = 200, array $headers = [])
    {
        $body = '';
        foreach ($events as $item) {
            $body .= static::formatEvent(
                $item['data'],
                $item['event'] ?? null,
                $item['id'] ?? null,
                $item['retry'] ?? null
            );
        }

        $sseHeaders = array_merge([
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ], $headers);

        parent::__construct($body, $status, $sseHeaders);
    }

    public static function formatEvent(mixed $data, ?string $event = null, ?string $id = null, ?int $retryMs = null): string
    {
        $chunk = '';
        if ($id !== null) {
            $chunk .= "id: {$id}\n";
        }
        if ($event !== null) {
            $chunk .= "event: {$event}\n";
        }
        if ($retryMs !== null) {
            $chunk .= "retry: {$retryMs}\n";
        }

        $serialized = is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_SLASHES);
        foreach (explode("\n", (string) $serialized) as $line) {
            $chunk .= "data: {$line}\n";
        }
        return $chunk . "\n";
    }
}
