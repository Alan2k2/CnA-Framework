<?php

declare(strict_types=1);

namespace CnA\Core\Cqrs;

use CnA\Contracts\Container\ContainerInterface;
use CnA\Core\Resilience\IdempotencyGuard;

/**
 * CQRS Command Bus for write/state-mutating operations with middleware pipeline & idempotency support.
 */
class CommandBus
{
    /** @var array<class-string, callable|string> */
    protected array $handlers = [];

    /** @var array<int, callable> */
    protected array $middleware = [];

    public function __construct(
        protected ?ContainerInterface $container = null,
        protected ?IdempotencyGuard $idempotency = null
    ) {
        $this->idempotency = $idempotency ?? new IdempotencyGuard();
    }

    public function register(string $commandClass, callable|string $handler): static
    {
        $this->handlers[$commandClass] = $handler;
        return $this;
    }

    public function pipe(callable $middleware): static
    {
        $this->middleware[] = $middleware;
        return $this;
    }

    public function dispatch(object $command, ?string $idempotencyKey = null): mixed
    {
        $runner = function () use ($command): mixed {
            $class = get_class($command);
            if (!isset($this->handlers[$class])) {
                throw new \InvalidArgumentException("No CQRS command handler registered for [{$class}].");
            }

            $handler = $this->handlers[$class];
            $core = function (object $cmd) use ($handler): mixed {
                if (is_string($handler)) {
                    $instance = $this->container !== null ? $this->container->make($handler) : new $handler();
                    return method_exists($instance, 'handle') ? $instance->handle($cmd) : $instance($cmd);
                }
                return $handler($cmd);
            };

            $pipeline = array_reduce(
                array_reverse($this->middleware),
                fn(callable $next, callable $mw) => fn(object $cmd) => $mw($cmd, $next),
                $core
            );

            return $pipeline($command);
        };

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            return $this->idempotency->executeOnce(get_class($command) . ':' . $idempotencyKey, $runner);
        }

        return $runner();
    }
}
