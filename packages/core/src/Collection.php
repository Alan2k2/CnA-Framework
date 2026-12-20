<?php

declare(strict_types=1);

namespace CnA\Core;

use ArrayAccess;
use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * Fluent, zero-dependency Collection utility for ergonomic array/model transformations.
 *
 * @template TKey of array-key
 * @template TValue
 * @implements IteratorAggregate<TKey, TValue>
 * @implements ArrayAccess<TKey, TValue>
 */
class Collection implements ArrayAccess, Countable, IteratorAggregate, JsonSerializable
{
    /** @param array<TKey, TValue> $items */
    public function __construct(protected array $items = [])
    {
    }

    /** @param iterable<TKey, TValue> $items */
    public static function make(iterable $items = []): static
    {
        if ($items instanceof self) {
            return new static($items->all());
        }
        return new static(is_array($items) ? $items : iterator_to_array($items));
    }

    public function all(): array
    {
        return $this->items;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return empty($this->items);
    }

    public function isNotEmpty(): bool
    {
        return !$this->isEmpty();
    }

    public function first(?callable $callback = null, mixed $default = null): mixed
    {
        if ($callback === null) {
            if (empty($this->items)) {
                return $default;
            }
            foreach ($this->items as $item) {
                return $item;
            }
        }

        foreach ($this->items as $key => $value) {
            if ($callback($value, $key)) {
                return $value;
            }
        }

        return $default;
    }

    public function last(?callable $callback = null, mixed $default = null): mixed
    {
        if ($callback === null) {
            return empty($this->items) ? $default : $this->items[array_key_last($this->items)];
        }

        $result = $default;
        foreach ($this->items as $key => $value) {
            if ($callback($value, $key)) {
                $result = $value;
            }
        }
        return $result;
    }

    public function map(callable $callback): static
    {
        $keys = array_keys($this->items);
        $items = array_map($callback, $this->items, $keys);
        return new static(array_combine($keys, $items) ?: []);
    }

    public function filter(?callable $callback = null): static
    {
        if ($callback === null) {
            return new static(array_filter($this->items));
        }
        return new static(array_filter($this->items, $callback, ARRAY_FILTER_USE_BOTH));
    }

    public function reject(callable $callback): static
    {
        return $this->filter(fn($value, $key) => !$callback($value, $key));
    }

    public function each(callable $callback): static
    {
        foreach ($this->items as $key => $item) {
            if ($callback($item, $key) === false) {
                break;
            }
        }
        return $this;
    }

    public function reduce(callable $callback, mixed $initial = null): mixed
    {
        return array_reduce($this->items, $callback, $initial);
    }

    public function pluck(string $valueKey, ?string $indexKey = null): static
    {
        $results = [];
        foreach ($this->items as $item) {
            $val = $this->extractValue($item, $valueKey);
            if ($indexKey === null) {
                $results[] = $val;
            } else {
                $key = $this->extractValue($item, $indexKey);
                $results[$key] = $val;
            }
        }
        return new static($results);
    }

    public function groupBy(string|callable $groupBy): static
    {
        $results = [];
        foreach ($this->items as $key => $item) {
            $groupKey = is_callable($groupBy) ? $groupBy($item, $key) : $this->extractValue($item, $groupBy);
            $results[(string) $groupKey][] = $item;
        }
        return new static(array_map(fn($group) => new static($group), $results));
    }

    public function keyBy(string|callable $keyBy): static
    {
        $results = [];
        foreach ($this->items as $key => $item) {
            $resolvedKey = is_callable($keyBy) ? $keyBy($item, $key) : $this->extractValue($item, $keyBy);
            $results[$resolvedKey] = $item;
        }
        return new static($results);
    }

    public function sortBy(string|callable $callback, bool $descending = false): static
    {
        $items = $this->items;
        uasort($items, function ($a, $b) use ($callback, $descending) {
            $valA = is_callable($callback) ? $callback($a) : $this->extractValue($a, $callback);
            $valB = is_callable($callback) ? $callback($b) : $this->extractValue($b, $callback);
            $cmp = $valA <=> $valB;
            return $descending ? -$cmp : $cmp;
        });
        return new static($items);
    }

    public function unique(string|callable|null $key = null): static
    {
        if ($key === null) {
            return new static(array_unique($this->items, SORT_REGULAR));
        }

        $exists = [];
        return $this->filter(function ($item, $idx) use ($key, &$exists) {
            $id = is_callable($key) ? $key($item, $idx) : $this->extractValue($item, $key);
            if (in_array($id, $exists, true)) {
                return false;
            }
            $exists[] = $id;
            return true;
        });
    }

    public function chunk(int $size): static
    {
        if ($size <= 0) {
            return new static([]);
        }
        $chunks = array_chunk($this->items, $size, true);
        return new static(array_map(fn($chunk) => new static($chunk), $chunks));
    }

    public function take(int $limit): static
    {
        if ($limit < 0) {
            return new static(array_slice($this->items, $limit, abs($limit)));
        }
        return new static(array_slice($this->items, 0, $limit));
    }

    public function sum(string|callable|null $callback = null): int|float
    {
        if ($callback === null) {
            return array_sum($this->items);
        }
        return $this->reduce(function ($carry, $item) use ($callback) {
            $val = is_callable($callback) ? $callback($item) : $this->extractValue($item, $callback);
            return $carry + (is_numeric($val) ? $val : 0);
        }, 0);
    }

    public function values(): static
    {
        return new static(array_values($this->items));
    }

    public function keys(): static
    {
        return new static(array_keys($this->items));
    }

    public function contains(mixed $value): bool
    {
        if (is_callable($value)) {
            foreach ($this->items as $k => $v) {
                if ($value($v, $k)) {
                    return true;
                }
            }
            return false;
        }
        return in_array($value, $this->items, true);
    }

    public function toArray(): array
    {
        return array_map(function ($value) {
            if ($value instanceof self) {
                return $value->toArray();
            }
            if (is_object($value) && method_exists($value, 'toArray')) {
                return $value->toArray();
            }
            if ($value instanceof JsonSerializable) {
                return $value->jsonSerialize();
            }
            return $value;
        }, $this->items);
    }

    public function toJson(int $flags = 0): string
    {
        return json_encode($this->jsonSerialize(), $flags | JSON_THROW_ON_ERROR);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function offsetExists(mixed $offset): bool
    {
        return array_key_exists($offset, $this->items);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->items[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset === null) {
            $this->items[] = $value;
        } else {
            $this->items[$offset] = $value;
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->items[$offset]);
    }

    protected function extractValue(mixed $item, string $key): mixed
    {
        foreach (explode('.', $key) as $segment) {
            if (is_array($item) && array_key_exists($segment, $item)) {
                $item = $item[$segment];
            } elseif (is_object($item)) {
                if (method_exists($item, 'getAttribute')) {
                    $item = $item->getAttribute($segment);
                } elseif (isset($item->{$segment})) {
                    $item = $item->{$segment};
                } else {
                    return null;
                }
            } else {
                return null;
            }
        }
        return $item;
    }
}
