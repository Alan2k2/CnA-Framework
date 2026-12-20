<?php

declare(strict_types=1);

namespace CnA\Http;

use CnA\Contracts\Core\ApplicationInterface;
use CnA\Contracts\Exceptions\AuthenticationException;
use CnA\Contracts\Exceptions\AuthorizationException;
use CnA\Contracts\Exceptions\LazyLoadingViolationException;
use CnA\Contracts\Exceptions\NotFoundException;
use CnA\Contracts\Exceptions\QueryBudgetExceededException;
use CnA\Contracts\Exceptions\SecurityException;
use CnA\Contracts\Exceptions\ValidationException;
use CnA\Contracts\Http\RequestInterface;
use CnA\Contracts\Http\ResponseInterface;
use CnA\Contracts\Routing\RouterInterface;
use CnA\Core\Pipeline;

class Kernel
{
    /** @var array<string> */
    protected array $middleware = [];

    /** @var callable|null */
    protected $customExceptionRenderer = null;

    public function __construct(
        protected ApplicationInterface $app,
        protected RouterInterface $router
    ) {
    }

    public function setMiddleware(array $middleware): static
    {
        $this->middleware = $middleware;
        return $this;
    }

    public function setExceptionRenderer(callable $renderer): static
    {
        $this->customExceptionRenderer = $renderer;
        return $this;
    }

    public function handle(RequestInterface $request): ResponseInterface
    {
        $this->app->bootstrap();

        if ($request->method() === 'OPTIONS') {
            return $this->applyCorsHeaders(new Response('', 204), $request);
        }

        try {
            $response = (new Pipeline($this->app))
                ->send($request)
                ->through($this->middleware)
                ->then(fn($req) => $this->router->dispatch($req));
        } catch (\Throwable $e) {
            $response = $this->handleException($e, $request);
        }

        return $this->applyCorsHeaders($response, $request);
    }

    protected function applyCorsHeaders(ResponseInterface $response, RequestInterface $request): ResponseInterface
    {
        $origin = (string) ($request->header('origin') ?? '');
        if ($origin === '') {
            return $response;
        }

        $configured = function_exists('env') ? (string) env('CORS_ALLOWED_ORIGINS', '') : '';
        $allowed = $configured !== ''
            ? array_map('trim', explode(',', $configured))
            : ['https://alan2k2.github.io', 'http://127.0.0.1:8000', 'http://localhost:8000', 'http://127.0.0.1:5173', 'http://localhost:5173'];

        $isAllowed = in_array('*', $allowed, true) || in_array($origin, $allowed, true);
        if (!$isAllowed) {
            return $response;
        }

        return $response
            ->withHeader('Access-Control-Allow-Origin', in_array('*', $allowed, true) ? '*' : $origin)
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
            ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Accept, Authorization, X-CSRF-TOKEN, X-Admin-Token, X-Requested-With, X-Tenant-ID')
            ->withHeader('Vary', 'Origin');
    }

    public function terminate(RequestInterface $request, ResponseInterface $response): void
    {
        $this->app->terminate();
    }

    protected function handleException(\Throwable $e, RequestInterface $request): ResponseInterface
    {
        if ($this->customExceptionRenderer !== null) {
            $custom = ($this->customExceptionRenderer)($e, $request);
            if ($custom instanceof ResponseInterface) {
                return $custom;
            }
        }

        $wantsJson = ($request instanceof Request) ? $request->expectsJson() : true;
        // Preserve JSON default for programmatic/CLI calls where Accept header is empty
        $accept = strtolower((string) $request->header('accept', ''));
        $wantsHtml = !$wantsJson && str_contains($accept, 'text/html');

        if ($e instanceof ValidationException) {
            if ($wantsHtml) {
                return $this->renderHtmlError(422, 'Validation Error', $e, $request);
            }
            return new JsonResponse([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        }

        if ($e instanceof AuthenticationException) {
            if ($wantsHtml) {
                return $this->renderHtmlError(401, 'Unauthenticated', $e, $request);
            }
            return new JsonResponse([
                'message' => $e->getMessage(),
            ], 401);
        }

        if ($e instanceof AuthorizationException) {
            if ($wantsHtml) {
                return $this->renderHtmlError(403, 'Forbidden', $e, $request);
            }
            return new JsonResponse([
                'message' => $e->getMessage(),
            ], 403);
        }

        if ($e instanceof NotFoundException) {
            if ($wantsHtml) {
                return $this->renderHtmlError(404, 'Not Found', $e, $request);
            }
            return new JsonResponse([
                'message' => $e->getMessage(),
            ], 404);
        }

        if ($e instanceof SecurityException) {
            $status = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 403;
            if ($wantsHtml) {
                return $this->renderHtmlError($status, 'Security Policy Violation', $e, $request);
            }
            return new JsonResponse([
                'error' => 'Security Policy Violation',
                'message' => $e->getMessage(),
            ], $status);
        }

        if ($e instanceof LazyLoadingViolationException || $e instanceof QueryBudgetExceededException) {
            if ($wantsHtml) {
                return $this->renderHtmlError(500, 'Database Guardrail Violation', $e, $request);
            }
            return new JsonResponse([
                'error' => 'Database Guardrail Violation',
                'message' => $e->getMessage(),
            ], 500);
        }

        $isProduction = $this->app->isProduction();

        if ($wantsHtml) {
            return $this->renderHtmlError(500, $isProduction ? 'Server Error' : get_class($e), $e, $request);
        }

        $payload = [
            'message' => $isProduction ? 'Server Error' : $e->getMessage(),
            'correlation_id' => $request->correlationId(),
        ];

        if (!$isProduction) {
            $payload['exception'] = get_class($e);
            $payload['file'] = $e->getFile();
            $payload['line'] = $e->getLine();
            $payload['trace'] = explode("\n", $e->getTraceAsString());
        }

        return new JsonResponse($payload, 500);
    }

    protected function renderHtmlError(int $status, string $title, \Throwable $e, RequestInterface $request): Response
    {
        $isProduction = $this->app->isProduction();
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $safeTitle = $esc($title);
        $safeMessage = $esc($isProduction && $status >= 500 ? 'An unexpected server error occurred.' : $e->getMessage());
        $corrId = $esc($request->correlationId());
        $method = $esc($request->method());
        $path = $esc($request->path());

        $debugSection = '';
        if (!$isProduction) {
            $hint = $this->suggestFixHint($e);
            $hintHtml = $hint !== null
                ? '<div class="hint"><strong>Quick-Fix Hint:</strong> ' . $esc($hint) . '</div>'
                : '';

            $snippet = $this->extractSourceSnippet($e->getFile(), $e->getLine());
            $safeClass = $esc(get_class($e));
            $safeFile = $esc($e->getFile()) . ':' . $e->getLine();
            $safeTrace = $esc($e->getTraceAsString());

            $debugSection = <<<HTML
            {$hintHtml}
            <div class="card">
                <div class="meta">{$safeClass} &mdash; <code>{$safeFile}</code></div>
                <pre class="code">{$snippet}</pre>
            </div>
            <div class="card">
                <div class="meta">Stack Trace</div>
                <pre class="trace">{$safeTrace}</pre>
            </div>
HTML;
        }

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$status} {$safeTitle} | CnA Framework</title>
<style>
  body{margin:0;background:#090d16;color:#f8fafc;font-family:system-ui,-apple-system,sans-serif;padding:2rem;}
  .wrap{max-width:960px;margin:0 auto;}
  .badge{display:inline-block;padding:.25rem .75rem;border-radius:999px;background:rgba(248,113,113,.15);color:#f87171;font-weight:700;font-size:.85rem;}
  h1{margin:.75rem 0 .5rem;font-size:1.75rem;}
  .msg{color:#cbd5e1;font-size:1.05rem;margin-bottom:1.25rem;}
  .req{font-family:monospace;color:#94a3b8;font-size:.85rem;margin-bottom:1.5rem;}
  .hint{background:rgba(56,189,248,.12);border:1px solid rgba(56,189,248,.35);color:#e0f2fe;padding:1rem;border-radius:10px;margin-bottom:1.25rem;}
  .card{background:#0f172a;border:1px solid rgba(148,163,184,.15);border-radius:10px;padding:1rem;margin-bottom:1rem;overflow:auto;}
  .meta{color:#38bdf8;font-size:.85rem;margin-bottom:.75rem;font-family:monospace;}
  pre{margin:0;font-family:ui-monospace,Consolas,monospace;font-size:.82rem;line-height:1.55;color:#e2e8f0;}
  .hl{background:rgba(248,113,113,.22);display:block;color:#fff;}
</style>
</head>
<body>
<div class="wrap">
  <span class="badge">HTTP {$status}</span>
  <h1>{$safeTitle}</h1>
  <div class="msg">{$safeMessage}</div>
  <div class="req">{$method} {$path} &bull; Correlation ID: {$corrId}</div>
  {$debugSection}
</div>
</body>
</html>
HTML;

        return new Response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    protected function suggestFixHint(\Throwable $e): ?string
    {
        if ($e instanceof LazyLoadingViolationException) {
            return 'N+1 protection prevented lazy loading. Use Model::with("relation")->get() to eager-load the relationship in O(1) queries.';
        }
        if ($e instanceof QueryBudgetExceededException) {
            return 'This request exceeded its SQL query budget. Run `php cna db:profile` or eager-load nested relations.';
        }
        if ($e instanceof NotFoundException) {
            return 'Verify the route path and HTTP method by running `php cna route:list`.';
        }
        if (str_contains($e->getMessage(), 'APP_KEY')) {
            return 'Run `php cna key:generate` to generate a cryptographically secure 256-bit AEAD APP_KEY.';
        }
        return null;
    }

    protected function extractSourceSnippet(string $file, int $line, int $radius = 5): string
    {
        if (!is_file($file) || !is_readable($file)) {
            return '';
        }
        $lines = @file($file);
        if (!is_array($lines)) {
            return '';
        }
        $start = max(1, $line - $radius);
        $end = min(count($lines), $line + $radius);
        $out = '';
        for ($i = $start; $i <= $end; $i++) {
            $code = htmlspecialchars(rtrim($lines[$i - 1], "\r\n"), ENT_QUOTES, 'UTF-8');
            $num = str_pad((string) $i, 4, ' ', STR_PAD_LEFT);
            $row = "{$num} | {$code}";
            $out .= ($i === $line) ? "<span class=\"hl\">{$row}</span>" : "{$row}\n";
        }
        return $out;
    }
}
