<?php

declare(strict_types=1);

namespace CnA\Http\OpenApi;

use CnA\Contracts\Routing\RouterInterface;

/**
 * Automatic OpenAPI 3.1.0 Specification Generator from registered CnA Router definitions.
 */
class OpenApiGenerator
{
    public function __construct(
        protected RouterInterface $router,
        protected string $title = 'CnA Framework API',
        protected string $version = '3.0.0'
    ) {
    }

    public function generate(): array
    {
        $paths = [];

        foreach ($this->router->getRoutes() as $route) {
            $uri = '/' . ltrim($route->getUri(), '/');
            $methods = $route->getMethods();
            $middleware = $route->getMiddleware();
            $name = $route->getName();

            preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)(\?)?\}/', $uri, $matches, PREG_SET_ORDER);
            $parameters = [];
            foreach ($matches as $m) {
                $parameters[] = [
                    'name' => $m[1],
                    'in' => 'path',
                    'required' => empty($m[2]),
                    'schema' => ['type' => 'string'],
                ];
            }

            $openApiPath = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\?\}/', '{$1}', $uri);

            foreach ($methods as $method) {
                $lower = strtolower($method);
                if ($lower === 'head' || $lower === 'options') {
                    continue;
                }

                $operation = [
                    'summary' => $name ?: strtoupper($lower) . ' ' . $openApiPath,
                    'operationId' => $name ? str_replace('.', '_', $name) : md5($lower . $openApiPath),
                    'responses' => [
                        '200' => ['description' => 'Successful response'],
                    ],
                ];

                if (!empty($parameters)) {
                    $operation['parameters'] = $parameters;
                }

                if (in_array('auth', $middleware, true)) {
                    $operation['security'] = [['bearerAuth' => []]];
                }

                if (in_array($lower, ['post', 'put', 'patch'], true)) {
                    $operation['requestBody'] = [
                        'content' => [
                            'application/json' => [
                                'schema' => ['type' => 'object'],
                            ],
                        ],
                    ];
                }

                $paths[$openApiPath][$lower] = $operation;
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => $this->title,
                'version' => $this->version,
                'description' => 'Auto-generated OpenAPI 3.1 specification by CnA Framework.',
            ],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                    ],
                ],
            ],
            'paths' => $paths,
        ];
    }

    public function renderDocsHtml(string $specUrl = '/docs/openapi.json'): string
    {
        $safeTitle = htmlspecialchars($this->title, ENT_QUOTES, 'UTF-8');
        $safeSpecUrl = htmlspecialchars($specUrl, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$safeTitle} — OpenAPI 3.1 Playground</title>
<style>
  body{margin:0;background:#090d16;color:#f8fafc;font-family:system-ui,-apple-system,sans-serif;padding:2rem;}
  .wrap{max-width:1040px;margin:0 auto;}
  h1{color:#38bdf8;margin-bottom:.25rem;}
  .sub{color:#94a3b8;margin-bottom:2rem;}
  .ep{background:#0f172a;border:1px solid rgba(148,163,184,.16);border-radius:10px;padding:1rem 1.25rem;margin-bottom:.75rem;display:flex;align-items:center;gap:1rem;}
  .m{padding:.25rem .6rem;border-radius:6px;font-weight:700;font-size:.78rem;text-transform:uppercase;min-width:56px;text-align:center;}
  .get{background:rgba(56,189,248,.18);color:#38bdf8;}
  .post{background:rgba(52,211,153,.18);color:#34d399;}
  .put,.patch{background:rgba(251,191,36,.18);color:#fbbf24;}
  .delete{background:rgba(248,113,113,.18);color:#f87171;}
  .p{font-family:monospace;font-size:.95rem;flex:1;}
  .s{color:#94a3b8;font-size:.85rem;}
</style>
</head>
<body>
<div class="wrap">
  <h1>{$safeTitle}</h1>
  <div class="sub">Interactive OpenAPI 3.1 Explorer &bull; Raw Spec: <a href="{$safeSpecUrl}" style="color:#38bdf8">{$safeSpecUrl}</a></div>
  <div id="endpoints">Loading specification...</div>
</div>
<script>
fetch('{$safeSpecUrl}').then(r=>r.json()).then(spec=>{
  const root=document.getElementById('endpoints');
  root.innerHTML='';
  Object.entries(spec.paths||{}).forEach(([path,methods])=>{
    Object.entries(methods).forEach(([method,op])=>{
      const el=document.createElement('div');
      el.className='ep';
      el.innerHTML='<span class="m '+method+'">'+method+'</span><span class="p">'+path+'</span><span class="s">'+(op.summary||'')+'</span>';
      root.appendChild(el);
    });
  });
});
</script>
</body>
</html>
HTML;
    }
}
