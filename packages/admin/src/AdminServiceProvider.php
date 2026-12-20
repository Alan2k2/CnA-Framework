<?php

declare(strict_types=1);

namespace CnA\Admin;

use CnA\Contracts\Routing\RouterInterface;
use CnA\Core\ServiceProvider;

class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AdminStudio::class, function ($app) {
            return new AdminStudio($app);
        });

        $this->app->alias(AdminStudio::class, 'admin.studio');
    }

    public function boot(): void
    {
        $config = $this->app->has('config') ? $this->app->make('config') : null;
        $enabled = $config ? (bool) $config->get('admin.enabled', true) : true;
        if (!$enabled) {
            return;
        }

        $prefix = $config ? (string) $config->get('admin.prefix', 'admin') : 'admin';

        if ($this->app->has(RouterInterface::class)) {
            /** @var RouterInterface $router */
            $router = $this->app->make(RouterInterface::class);

            $router->get("/{$prefix}", [AdminController::class, 'dashboard'])->name('admin.dashboard');
            $router->get("/{$prefix}/api/overview", [AdminController::class, 'overview'])->name('admin.api.overview');
            $router->get("/{$prefix}/api/routes", [AdminController::class, 'routes'])->name('admin.api.routes');
            $router->get("/{$prefix}/api/security", [AdminController::class, 'security'])->name('admin.api.security');
            $router->get("/{$prefix}/api/environment", [AdminController::class, 'environment'])->name('admin.api.environment');
            $router->get("/{$prefix}/api/traces", [AdminController::class, 'traces'])->name('admin.api.traces');
            $router->post("/{$prefix}/api/features/toggle", [AdminController::class, 'toggleFeature'])->name('admin.api.features.toggle');
            $router->post("/{$prefix}/api/cache/clear", [AdminController::class, 'clearCache'])->name('admin.api.cache.clear');

            // Auto-generated OpenAPI 3.1 Docs & Playground
            $router->get('/docs', [AdminController::class, 'apiDocs'])->name('api.docs');
            $router->get('/docs/openapi.json', [AdminController::class, 'openApiSpec'])->name('api.docs.spec');
        }
    }
}
