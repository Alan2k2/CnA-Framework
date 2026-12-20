<?php

declare(strict_types=1);

namespace CnA\Orm;

/**
 * Lightweight Model Factory for effortless test fixtures and database seeding.
 */
abstract class Factory
{
    /** @var class-string<Model> */
    protected string $model;

    protected int $count = 1;

    /** @var array<int, array|callable> */
    protected array $states = [];

    abstract public function definition(): array;

    public static function new(): static
    {
        return new static();
    }

    public function count(int $count): static
    {
        $clone = clone $this;
        $clone->count = max(1, $count);
        return $clone;
    }

    public function state(array|callable $state): static
    {
        $clone = clone $this;
        $clone->states[] = $state;
        return $clone;
    }

    /**
     * Build one or many unpersisted model instances.
     *
     * @return Model|array<int, Model>
     */
    public function make(array $overrides = []): Model|array
    {
        $instances = [];
        for ($i = 0; $i < $this->count; $i++) {
            $attributes = $this->resolveAttributes($overrides, $i);
            $modelClass = $this->model;
            $instance = new $modelClass();
            foreach ($attributes as $k => $v) {
                $instance->setAttribute($k, $v);
            }
            $instances[] = $instance;
        }
        return $this->count === 1 ? $instances[0] : $instances;
    }

    /**
     * Create and persist one or many model instances.
     *
     * @return Model|array<int, Model>
     */
    public function create(array $overrides = []): Model|array
    {
        $built = $this->make($overrides);
        if (is_array($built)) {
            foreach ($built as $model) {
                $model->save();
            }
            return $built;
        }
        $built->save();
        return $built;
    }

    protected function resolveAttributes(array $overrides, int $index): array
    {
        $attributes = $this->definition();
        foreach ($this->states as $state) {
            $delta = is_callable($state) ? $state($attributes, $index) : $state;
            $attributes = array_merge($attributes, (array) $delta);
        }
        return array_merge($attributes, $overrides);
    }
}
