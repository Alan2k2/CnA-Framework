<?php

declare(strict_types=1);

namespace CnA\Http\Resources;

use CnA\Http\JsonResponse;
use JsonSerializable;

/**
 * Clean API Resource transformer layer for Models, DTOs, and Collections.
 */
abstract class JsonResource implements JsonSerializable
{
    public function __construct(protected mixed $resource)
    {
    }

    public static function make(mixed $resource): static
    {
        return new static($resource);
    }

    /**
     * Transform an iterable collection of resources into an array of payloads.
     */
    public static function collection(iterable $resources): array
    {
        $items = [];
        foreach ($resources as $resource) {
            $items[] = (new static($resource))->toArray();
        }
        return ['data' => $items];
    }

    abstract public function toArray(): array;

    public function toResponse(int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse(['data' => $this->toArray()], $status, $headers);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
