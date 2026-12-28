<?php

declare(strict_types=1);

namespace App\Providers;

use CnA\Core\ServiceProvider;

/**
 * Laravel-style Application Service Provider.
 * Register your app bindings, AI tools, MCP resources, CQRS handlers, and Admin models here.
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind application services & repositories
    }

    public function boot(): void
    {
        // Bootstrap routes, event listeners, AI tools, or feature flags
    }
}
