<?php

declare(strict_types=1);

namespace CnA\Core\Facades;

use CnA\Container\Container;

/**
 * Base Laravel-style Static Facade proxying calls cleanly to the DI Container.
 */
abstract class Facade
{
    abstract protected static function getFacadeAccessor(): string;

    public static function getFacadeRoot(): mixed
    {
        $container = Container::getInstance();
        if ($container === null) {
            throw new \RuntimeException('CnA Container has not been initialized.');
        }
        return $container->make(static::getFacadeAccessor());
    }

    public static function __callStatic(string $method, array $arguments): mixed
    {
        $instance = static::getFacadeRoot();
        return $instance->{$method}(...$arguments);
    }
}
