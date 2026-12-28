<?php

declare(strict_types=1);

use CnA\Config\Config;
use CnA\Config\Env;
use CnA\Container\Container;
use CnA\Contracts\Core\ApplicationInterface;
use CnA\Contracts\Exceptions\NotFoundException;
use CnA\Contracts\Http\ResponseInterface;
use CnA\Contracts\Routing\RouterInterface;
use CnA\Http\JsonResponse;
use CnA\Http\Response;

if (!function_exists('app')) {
    function app(?string $abstract = null, array $parameters = []): mixed
    {
        $container = Container::getInstance();
        if ($abstract === null) {
            return $container;
        }
        return $container->make($abstract, $parameters);
    }
}

if (!function_exists('config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        /** @var Config $config */
        $config = app('config');
        if ($key === null) {
            return $config;
        }
        return $config->get($key, $default);
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('response')) {
    function response(string $content = '', int $status = 200, array $headers = []): Response
    {
        return new Response($content, $status, $headers);
    }
}

if (!function_exists('view')) {
    function view(string $viewName, array $data = [], int $status = 200, array $headers = []): Response
    {
        $html = \CnA\Core\View::make($viewName, $data);
        $headers['Content-Type'] = 'text/html; charset=UTF-8';
        return new Response($html, $status, $headers);
    }
}

if (!function_exists('json')) {
    function json(mixed $data = [], int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse($data, $status, $headers);
    }
}

if (!function_exists('route')) {
    function route(string $name, array $parameters = []): string
    {
        /** @var RouterInterface $router */
        $router = app(RouterInterface::class);
        return $router->route($name, $parameters);
    }
}

if (!function_exists('abort')) {
    function abort(int $code, string $message = ''): never
    {
        if ($code === 404) {
            throw new NotFoundException($message ?: 'Resource not found.');
        }
        throw new \RuntimeException($message ?: "HTTP error {$code}", $code);
    }
}

if (!function_exists('bcrypt')) {
    function bcrypt(string $value, array $options = []): string
    {
        $cost = $options['cost'] ?? 12;
        return password_hash($value, PASSWORD_BCRYPT, ['cost' => $cost]);
    }
}

if (!function_exists('feature')) {
    function feature(string $name, array $context = []): bool
    {
        $container = Container::getInstance();
        if ($container->has(\CnA\Contracts\Features\FeatureFlagManagerInterface::class)) {
            /** @var \CnA\Contracts\Features\FeatureFlagManagerInterface $manager */
            $manager = $container->make(\CnA\Contracts\Features\FeatureFlagManagerInterface::class);
            return $manager->active($name, $context);
        }
        return false;
    }
}

if (!function_exists('tenant')) {
    function tenant(): ?\CnA\Contracts\Tenancy\TenantInterface
    {
        $container = Container::getInstance();
        if ($container->has(\CnA\Contracts\Tenancy\TenantManagerInterface::class)) {
            /** @var \CnA\Contracts\Tenancy\TenantManagerInterface $manager */
            $manager = $container->make(\CnA\Contracts\Tenancy\TenantManagerInterface::class);
            return $manager->current();
        }
        return null;
    }
}

if (!function_exists('workflow')) {
    function workflow(?string $name = null): mixed
    {
        $container = Container::getInstance();
        if ($container->has(\CnA\Contracts\Workflow\WorkflowEngineInterface::class)) {
            /** @var \CnA\Contracts\Workflow\WorkflowEngineInterface $engine */
            $engine = $container->make(\CnA\Contracts\Workflow\WorkflowEngineInterface::class);
            return $name !== null ? $engine->get($name) : $engine;
        }
        return null;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $to = '/', int $status = 302, array $headers = []): \CnA\Http\RedirectResponse
    {
        return new \CnA\Http\RedirectResponse($to, $status, $headers);
    }
}

if (!function_exists('back')) {
    function back(int $status = 302, string $fallback = '/'): \CnA\Http\RedirectResponse
    {
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $hostOnly = explode(':', $host)[0];

        $target = \CnA\Http\RedirectResponse::isSafeRedirectUrl($referer, $hostOnly)
            ? $referer
            : $fallback;

        return new \CnA\Http\RedirectResponse($target, $status);
    }
}

if (!function_exists('collect')) {
    function collect(iterable $items = []): \CnA\Core\Collection
    {
        return \CnA\Core\Collection::make($items);
    }
}

if (!function_exists('now')) {
    function now(?\DateTimeZone $tz = null): \DateTimeImmutable
    {
        $container = Container::getInstance();
        if ($container !== null && $container->has(\CnA\Contracts\Support\ClockInterface::class)) {
            $now = $container->make(\CnA\Contracts\Support\ClockInterface::class)->now();
            return $tz !== null ? $now->setTimezone($tz) : $now;
        }
        return new \DateTimeImmutable('now', $tz);
    }
}

if (!function_exists('auth')) {
    function auth(): ?\CnA\Auth\AuthManager
    {
        $container = Container::getInstance();
        if ($container !== null && $container->has(\CnA\Auth\AuthManager::class)) {
            return $container->make(\CnA\Auth\AuthManager::class);
        }
        return null;
    }
}

if (!function_exists('session')) {
    function session(?string $key = null, mixed $default = null): mixed
    {
        $container = Container::getInstance();
        if ($container === null || !$container->has(\CnA\Auth\SessionManager::class)) {
            return $key === null ? null : $default;
        }
        /** @var \CnA\Auth\SessionManager $manager */
        $manager = $container->make(\CnA\Auth\SessionManager::class);
        if ($key === null) {
            return $manager;
        }
        return $manager->get($key, $default);
    }
}

if (!function_exists('cache')) {
    function cache(?string $key = null, mixed $default = null): mixed
    {
        $container = Container::getInstance();
        if ($container === null || !$container->has(\CnA\Contracts\Cache\CacheInterface::class)) {
            return $key === null ? null : $default;
        }
        $store = $container->make(\CnA\Contracts\Cache\CacheInterface::class);
        if ($key === null) {
            return $store;
        }
        return $store->get($key, $default);
    }
}

if (!function_exists('logger')) {
    function logger(?string $message = null, array $context = []): mixed
    {
        $container = Container::getInstance();
        if ($container === null || !$container->has(\CnA\Contracts\Logging\LoggerInterface::class)) {
            return null;
        }
        $log = $container->make(\CnA\Contracts\Logging\LoggerInterface::class);
        if ($message !== null) {
            $log->info($message, $context);
        }
        return $log;
    }
}

if (!function_exists('event')) {
    function event(string|object $event, array $payload = []): void
    {
        $container = Container::getInstance();
        if ($container !== null && $container->has(\CnA\Contracts\Events\EventDispatcherInterface::class)) {
            $container->make(\CnA\Contracts\Events\EventDispatcherInterface::class)->dispatch($event, $payload);
        }
    }
}

if (!function_exists('dispatch')) {
    function dispatch(object|string $job, array $data = [], ?string $queue = null): mixed
    {
        $container = Container::getInstance();
        if ($container !== null && $container->has(\CnA\Contracts\Queue\QueueInterface::class)) {
            return $container->make(\CnA\Contracts\Queue\QueueInterface::class)->push($job, $data, $queue);
        }
        return null;
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        $sess = session();
        if ($sess instanceof \CnA\Auth\SessionManager) {
            return $sess->token();
        }
        return \CnA\Security\CsrfTokenManager::generateToken();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        $token = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="_token" value="' . $token . '">';
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = null): mixed
    {
        $oldInput = session('_old_input', []);
        return is_array($oldInput) && array_key_exists($key, $oldInput) ? $oldInput[$key] : $default;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $container = Container::getInstance();
        if ($container !== null && $container->has(\CnA\Contracts\Frontend\AssetManagerInterface::class)) {
            return $container->make(\CnA\Contracts\Frontend\AssetManagerInterface::class)->asset($path);
        }
        return '/' . ltrim($path, '/');
    }
}

if (!function_exists('dump')) {
    function dump(mixed ...$vars): void
    {
        $isCli = PHP_SAPI === 'cli';
        foreach ($vars as $var) {
            if ($isCli) {
                fwrite(STDOUT, "\033[36m[CnA Dump]\033[0m " . var_export($var, true) . PHP_EOL);
            } else {
                echo '<pre style="background:#0f172a;color:#38bdf8;padding:12px;border-radius:8px;font-family:monospace;font-size:13px;overflow:auto;">'
                    . htmlspecialchars(var_export($var, true), ENT_QUOTES, 'UTF-8')
                    . '</pre>';
            }
        }
    }
}

if (!function_exists('dd')) {
    function dd(mixed ...$vars): never
    {
        dump(...$vars);
        exit(1);
    }
}

if (!function_exists('retry')) {
    function retry(int $times, callable $callback, int $sleepMilliseconds = 0): mixed
    {
        $attempts = 0;
        beginning:
        $attempts++;
        try {
            return $callback($attempts);
        } catch (\Throwable $e) {
            if ($attempts >= $times) {
                throw $e;
            }
            if ($sleepMilliseconds > 0) {
                usleep($sleepMilliseconds * 1000);
            }
            goto beginning;
        }
    }
}

if (!function_exists('tap')) {
    function tap(mixed $value, callable $callback): mixed
    {
        $callback($value);
        return $value;
    }
}

if (!function_exists('value')) {
    function value(mixed $value, mixed ...$args): mixed
    {
        return $value instanceof \Closure ? $value(...$args) : $value;
    }
}

if (!function_exists('blank')) {
    function blank(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_string($value)) {
            return trim($value) === '';
        }
        if (is_numeric($value) || is_bool($value)) {
            return false;
        }
        if ($value instanceof \Countable) {
            return count($value) === 0;
        }
        return empty($value);
    }
}

if (!function_exists('filled')) {
    function filled(mixed $value): bool
    {
        return !blank($value);
    }
}
