<?php

declare(strict_types=1);

namespace CnA\Core\Cqrs;

use CnA\Contracts\Container\ContainerInterface;

/**
 * CQRS Query Bus for side-effect-free read queries with middleware pipeline.
 */
class QueryBus
{
    /** @var array<class-string, callable|string> */
    protected array $handlers = [];

    /** @var array<int, callable> */
    protected array $middleware = [];

    public function __construct(protected ?ContainerInterface $container = null)
    {
    }

    public function register(string $queryClass, callable|string $handler): static
    {
        $this->handlers[$queryClass] = $handler;
        return $this;
    }

    public function pipe(callable $middleware): static
    {
        $this->middleware[] = $middleware;
        return $this;
    }

    public function ask(object $query): mixed
    {
        $class = get_class($query);
        if (!isset($this->handlers[$class])) {
            throw new \InvalidArgumentException("No CQRS query handler registered for [{$class}].");
        }

        $handler = $this->handlers[$class];
        $core = function (object $q) use ($handler): mixed {
            if (is_string($handler)) {
                $instance = $this->container !== null ? $this->container->make($handler) : new $handler();
                return method_exists($instance, 'handle') ? $instance->handle($q) : $instance($q);
            }
            return $handler($q);
        };

        $pipeline = array_reduce(
            array_reverse($this->middleware),
            fn(callable $next, callable $mw) => fn(object $q) => $mw($q, $next),
            $core
        );

        return $pipeline($query);
    }
}
