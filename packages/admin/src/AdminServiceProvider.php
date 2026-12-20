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

        $this->app->singleton(\CnA\Admin\Crud\AdminRegistry::class, function ($app) {
            return new \CnA\Admin\Crud\AdminRegistry($app);
        });
        $this->app->alias(\CnA\Admin\Crud\AdminRegistry::class, 'admin.registry');

        $this->app->singleton(\CnA\Security\AuditLogger::class, fn() => new \CnA\Security\AuditLogger());
        $this->app->singleton(\CnA\Security\Firewall\SecurityFirewall::class, fn() => new \CnA\Security\Firewall\SecurityFirewall());
        $this->app->singleton(\CnA\Security\BruteForceGuard::class, fn() => new \CnA\Security\BruteForceGuard());

        $this->app->singleton(\CnA\Ai\Chatbot\ChatbotManager::class, function ($app) {
            $ai = $app->has(\CnA\Ai\AiManager::class) ? $app->make(\CnA\Ai\AiManager::class) : null;
            return new \CnA\Ai\Chatbot\ChatbotManager($ai);
        });
        $this->app->alias(\CnA\Ai\Chatbot\ChatbotManager::class, 'chatbots');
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
            $router->get("/{$prefix}/api/audit", [AdminController::class, 'auditLog'])->name('admin.api.audit');

            // Django-style Auto-CRUD Model Admin API
            $router->get("/{$prefix}/api/models", [AdminController::class, 'modelsList'])->name('admin.api.models');
            $router->get("/{$prefix}/api/models/{model}", [AdminController::class, 'modelRecords'])->name('admin.api.models.records');
            $router->post("/{$prefix}/api/models/{model}", [AdminController::class, 'modelCreate'])->name('admin.api.models.create');
            $router->put("/{$prefix}/api/models/{model}/{id}", [AdminController::class, 'modelUpdate'])->name('admin.api.models.update');
            $router->delete("/{$prefix}/api/models/{model}/{id}", [AdminController::class, 'modelDelete'])->name('admin.api.models.delete');

            // Turnkey AI Chatbot API & Embeddable Widget
            $router->get('/api/v1/chatbots', [AdminController::class, 'chatbotsList'])->name('api.chatbots.list');
            $router->post('/api/v1/chatbot/{bot}/chat', [AdminController::class, 'chatbotReply'])->name('api.chatbots.chat');
            $router->get('/api/v1/chatbot/{bot}/widget.js', [AdminController::class, 'chatbotWidget'])->name('api.chatbots.widget');

            // Auto-generated OpenAPI 3.1 Docs & Playground
            $router->get('/docs', [AdminController::class, 'apiDocs'])->name('api.docs');
            $router->get('/docs/openapi.json', [AdminController::class, 'openApiSpec'])->name('api.docs.spec');
        }
    }
}
