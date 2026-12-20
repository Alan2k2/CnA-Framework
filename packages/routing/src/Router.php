<?php

declare(strict_types=1);

namespace CnA\Routing;

use CnA\Contracts\Container\ContainerInterface;
use CnA\Contracts\Exceptions\NotFoundException;
use CnA\Contracts\Http\RequestInterface;
use CnA\Contracts\Http\ResponseInterface;
use CnA\Contracts\Routing\RouteDefinitionInterface;
use CnA\Contracts\Routing\RouterInterface;
use CnA\Core\Pipeline;
use CnA\Http\JsonResponse;
use CnA\Http\Response;

class Router implements RouterInterface
{
    /** @var array<Route> */
    protected array $routes = [];

    /** @var array<string, Route> */
    protected array $namedRoutes = [];

    /** @var array<array{prefix: string, middleware: array}> */
    protected array $groupStack = [];

    /** @var array<string, string> */
    protected array $middlewareAliases = [];

    protected ?Route $fallbackRoute = null;

    public function __construct(protected ?ContainerInterface $container = null)
    {
    }

    public function aliasMiddleware(string $alias, string $class): void
    {
        $this->middlewareAliases[$alias] = $class;
    }

    public function get(string $uri, callable|string|array $action): RouteDefinitionInterface
    {
        return $this->addRoute(['GET', 'HEAD'], $uri, $action);
    }

    public function post(string $uri, callable|string|array $action): RouteDefinitionInterface
    {
        return $this->addRoute(['POST'], $uri, $action);
    }

    public function put(string $uri, callable|string|array $action): RouteDefinitionInterface
    {
        return $this->addRoute(['PUT'], $uri, $action);
    }

    public function patch(string $uri, callable|string|array $action): RouteDefinitionInterface
    {
        return $this->addRoute(['PATCH'], $uri, $action);
    }

    public function delete(string $uri, callable|string|array $action): RouteDefinitionInterface
    {
        return $this->addRoute(['DELETE'], $uri, $action);
    }

    public function options(string $uri, callable|string|array $action): RouteDefinitionInterface
    {
        return $this->addRoute(['OPTIONS'], $uri, $action);
    }

    public function any(string $uri, callable|string|array $action): RouteDefinitionInterface
    {
        return $this->addRoute(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], $uri, $action);
    }

    public function match(array $methods, string $uri, callable|string|array $action): RouteDefinitionInterface
    {
        return $this->addRoute($methods, $uri, $action);
    }

    /**
     * Register standard REST API resource routes (index, store, show, update, destroy).
     */
    public function apiResource(string $name, string $controller): void
    {
        $base = '/' . trim($name, '/');
        $param = rtrim(basename($base), 's') ?: 'id';

        $this->get($base, [$controller, 'index'])->name("{$name}.index");
        $this->post($base, [$controller, 'store'])->name("{$name}.store");
        $this->get("{$base}/{{$param}}", [$controller, 'show'])->name("{$name}.show");
        $this->put("{$base}/{{$param}}", [$controller, 'update'])->name("{$name}.update");
        $this->patch("{$base}/{{$param}}", [$controller, 'update']);
        $this->delete("{$base}/{{$param}}", [$controller, 'destroy'])->name("{$name}.destroy");
    }

    /**
     * Register full web resource routes including create and edit views.
     */
    public function resource(string $name, string $controller): void
    {
        $base = '/' . trim($name, '/');
        $param = rtrim(basename($base), 's') ?: 'id';

        $this->get($base, [$controller, 'index'])->name("{$name}.index");
        $this->get("{$base}/create", [$controller, 'create'])->name("{$name}.create");
        $this->post($base, [$controller, 'store'])->name("{$name}.store");
        $this->get("{$base}/{{$param}}", [$controller, 'show'])->name("{$name}.show");
        $this->get("{$base}/{{$param}}/edit", [$controller, 'edit'])->name("{$name}.edit");
        $this->put("{$base}/{{$param}}", [$controller, 'update'])->name("{$name}.update");
        $this->patch("{$base}/{{$param}}", [$controller, 'update']);
        $this->delete("{$base}/{{$param}}", [$controller, 'destroy'])->name("{$name}.destroy");
    }

    /**
     * Register a fallback route invoked when no other route matches.
     */
    public function fallback(callable|string|array $action): RouteDefinitionInterface
    {
        $this->fallbackRoute = new Route(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], '/{fallback}', $action);
        return $this->fallbackRoute;
    }

    /**
     * Discover and register routes declared with PHP 8.4 #[Route(...)] attributes on a controller class.
     */
    public function registerControllerAttributes(string $controllerClass): void
    {
        $ref = new \ReflectionClass($controllerClass);
        foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(\CnA\Routing\Attributes\Route::class) as $attr) {
                /** @var \CnA\Routing\Attributes\Route $meta */
                $meta = $attr->newInstance();
                $def = $this->match($meta->methods, $meta->uri, [$controllerClass, $method->getName()]);
                if ($meta->name !== null) {
                    $def->name($meta->name);
                }
                if (!empty($meta->middleware)) {
                    $def->middleware($meta->middleware);
                }
            }
        }
    }

    /**
     * Export serializable controller-based routes for production route caching.
     */
    public function exportRoutes(): array
    {
        $exported = [];
        foreach ($this->routes as $route) {
            $action = $route->getAction();
            if ($action instanceof \Closure) {
                continue;
            }
            $exported[] = [
                'methods' => $route->getMethods(),
                'uri' => $route->getUri(),
                'action' => $action,
                'name' => $route->getName(),
                'middleware' => $route->getMiddleware(),
            ];
        }
        return $exported;
    }

    /**
     * Load previously exported cached route definitions.
     */
    public function loadCachedRoutes(array $cachedRoutes): void
    {
        foreach ($cachedRoutes as $item) {
            $def = $this->addRoute($item['methods'], $item['uri'], $item['action']);
            if (!empty($item['name'])) {
                $def->name($item['name']);
            }
            if (!empty($item['middleware'])) {
                $def->middleware($item['middleware']);
            }
        }
    }

    public function group(array $attributes, callable $callback): void
    {
        $this->groupStack[] = $attributes;
        $callback($this);
        array_pop($this->groupStack);
    }

    public function dispatch(RequestInterface $request): ResponseInterface
    {
        $method = $request->method();
        $path = $request->path();

        $matchedRoute = null;
        foreach ($this->routes as $route) {
            if ($route->matches($method, $path)) {
                $matchedRoute = $route;
                break;
            }
        }

        if ($matchedRoute === null) {
            if ($this->fallbackRoute !== null) {
                $matchedRoute = $this->fallbackRoute;
            } else {
                throw new NotFoundException("Route not found: {$method} {$path}", 404);
            }
        }

        // Add parameters as request attributes
        foreach ($matchedRoute->getParameters() as $key => $val) {
            $request = $request->withAttribute($key, $val);
        }

        $middlewareClasses = array_map(
            fn($m) => $this->middlewareAliases[$m] ?? $m,
            $matchedRoute->getMiddleware()
        );

        $response = (new Pipeline($this->container))
            ->send($request)
            ->through($middlewareClasses)
            ->then(fn($req) => $this->runRoute($matchedRoute, $req));

        // RFC 9110 §9.3.2: HEAD responses must be identical to GET headers but contain an empty body
        if (strtoupper($method) === 'HEAD') {
            $response = $response->withBody('');
        }

        return $response;
    }

    public function route(string $name, array $parameters = []): string
    {
        $route = $this->namedRoutes[$name] ?? null;
        if ($route === null) {
            throw new \InvalidArgumentException("Route [{$name}] not found.");
        }

        $uri = $route->getUri();
        foreach ($parameters as $key => $value) {
            $uri = str_replace(["{{$key}}", "{{$key}?}"], (string) $value, $uri);
        }

        // Strip remaining optional parameters
        $uri = preg_replace('/\/\{[a-zA-Z_][a-zA-Z0-9_]*\?\}/', '', $uri);

        return $uri;
    }

    public function getRoutes(): array
    {
        return $this->routes;
    }

    protected function addRoute(array $methods, string $uri, callable|string|array $action): RouteDefinitionInterface
    {
        $prefix = $this->getCurrentPrefix();
        $fullUri = $prefix !== '' ? '/' . trim($prefix, '/') . '/' . ltrim($uri, '/') : $uri;

        $route = new Route($methods, $fullUri, $action);

        $groupMiddleware = $this->getCurrentMiddleware();
        if (!empty($groupMiddleware)) {
            $route->middleware($groupMiddleware);
        }

        $this->routes[] = $route;

        // Wrap to register route name if changed
        return new class($route, $this) implements RouteDefinitionInterface {
            public function __construct(private Route $route, private Router $router) {}

            public function name(string $name): static {
                $this->route->name($name);
                $this->router->registerNamedRoute($name, $this->route);
                return $this;
            }

            public function middleware(array|string $middleware): static {
                $this->route->middleware($middleware);
                return $this;
            }

            public function where(string|array $name, ?string $expression = null): static {
                $this->route->where($name, $expression);
                return $this;
            }

            public function getName(): ?string { return $this->route->getName(); }
            public function getMiddleware(): array { return $this->route->getMiddleware(); }
            public function getUri(): string { return $this->route->getUri(); }
            public function getMethods(): array { return $this->route->getMethods(); }
            public function getAction(): callable|string|array { return $this->route->getAction(); }
        };
    }

    public function registerNamedRoute(string $name, Route $route): void
    {
        $this->namedRoutes[$name] = $route;
    }

    protected function runRoute(Route $route, RequestInterface $request): ResponseInterface
    {
        $action = $route->getAction();
        $routeParams = $this->resolveModelBindings($action, $route->getParameters());
        $params = array_merge(['request' => $request], $routeParams);

        $result = null;
        if ($this->container !== null && method_exists($this->container, 'call')) {
            $result = $this->container->call($action, $params);
        } elseif (is_callable($action)) {
            $result = $action($request, ...array_values($routeParams));
        } elseif (is_array($action) && count($action) === 2) {
            [$class, $method] = $action;
            $instance = is_string($class) ? new $class() : $class;
            $result = $instance->{$method}($request, ...array_values($routeParams));
        }

        if ($result instanceof ResponseInterface) {
            return $result;
        }

        if (is_array($result) || $result instanceof \JsonSerializable) {
            return new JsonResponse($result);
        }

        return new Response((string) $result);
    }

    /**
     * Implicit Route Model Binding: resolves route parameters whose controller type-hint extends CnA\Orm\Model.
     */
    protected function resolveModelBindings(callable|string|array $action, array $parameters): array
    {
        if (empty($parameters)) {
            return $parameters;
        }

        try {
            $reflector = is_array($action) && count($action) === 2
                ? new \ReflectionMethod($action[0], $action[1])
                : ($action instanceof \Closure ? new \ReflectionFunction($action) : null);
        } catch (\ReflectionException) {
            return $parameters;
        }

        if ($reflector === null) {
            return $parameters;
        }

        foreach ($reflector->getParameters() as $param) {
            $paramName = $param->getName();
            if (!array_key_exists($paramName, $parameters)) {
                continue;
            }
            $type = $param->getType();
            if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }
            $className = $type->getName();
            if (is_subclass_of($className, \CnA\Orm\Model::class) && method_exists($className, 'find')) {
                $model = $className::find($parameters[$paramName]);
                if ($model === null) {
                    if ($param->allowsNull()) {
                        $parameters[$paramName] = null;
                    } else {
                        throw new NotFoundException("Model [{$className}] with key [{$parameters[$paramName]}] not found.", 404);
                    }
                } else {
                    $parameters[$paramName] = $model;
                }
            }
        }

        return $parameters;
    }

    protected function getCurrentPrefix(): string
    {
        $prefixes = array_column($this->groupStack, 'prefix');
        return implode('', array_map(fn($p) => '/' . trim($p, '/'), array_filter($prefixes)));
    }

    protected function getCurrentMiddleware(): array
    {
        $middlewares = [];
        foreach ($this->groupStack as $group) {
            if (isset($group['middleware'])) {
                $middlewares = array_merge($middlewares, (array) $group['middleware']);
            }
        }
        return $middlewares;
    }
}

