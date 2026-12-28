<?php

declare(strict_types=1);

namespace CnA\Core\Facades;

use CnA\Contracts\Cache\CacheInterface;

class Cache extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CacheInterface::class;
    }

    public static function remember(string $key, int $ttlSeconds, callable $callback): mixed
    {
        $store = static::getFacadeRoot();
        $existing = $store->get($key);
        if ($existing !== null) {
            return $existing;
        }
        $value = $callback();
        $store->set($key, $value, $ttlSeconds);
        return $value;
    }
}
