<?php

declare(strict_types=1);

namespace CnA\Orm;

use CnA\Core\Collection;
use JsonSerializable;

/**
 * Standardized Paginator for ORM models and API responses.
 */
class Paginator implements JsonSerializable
{
    protected int $lastPage;

    public function __construct(
        protected array $items,
        protected int $total,
        protected int $perPage = 15,
        protected int $currentPage = 1,
        protected string $path = '/'
    ) {
        $this->perPage = max(1, $perPage);
        $this->currentPage = max(1, $currentPage);
        $this->lastPage = max(1, (int) ceil($total / $this->perPage));
    }

    public function items(): array
    {
        return $this->items;
    }

    public function collection(): Collection
    {
        return Collection::make($this->items);
    }

    public function total(): int
    {
        return $this->total;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function lastPage(): int
    {
        return $this->lastPage;
    }

    public function hasMorePages(): bool
    {
        return $this->currentPage < $this->lastPage;
    }

    public function nextPageUrl(): ?string
    {
        return $this->hasMorePages() ? "{$this->path}?page=" . ($this->currentPage + 1) : null;
    }

    public function prevPageUrl(): ?string
    {
        return $this->currentPage > 1 ? "{$this->path}?page=" . ($this->currentPage - 1) : null;
    }

    public function toArray(): array
    {
        return [
            'data' => array_map(
                fn($item) => ($item instanceof JsonSerializable) ? $item->jsonSerialize() : $item,
                $this->items
            ),
            'meta' => [
                'current_page' => $this->currentPage,
                'per_page' => $this->perPage,
                'total' => $this->total,
                'last_page' => $this->lastPage,
                'has_more' => $this->hasMorePages(),
            ],
            'links' => [
                'prev' => $this->prevPageUrl(),
                'next' => $this->nextPageUrl(),
            ],
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
