<?php

declare(strict_types=1);

namespace Tests\Feature;

use CnA\Testing\TestCase;

class V3EcosystemFeatureTest extends TestCase
{
    public function testOpenApiDocsAndSpecEndpointsRespond(): void
    {
        $spec = $this->get('/docs/openapi.json');
        $spec->assertOk()
            ->assertJsonPath('openapi', '3.1.0')
            ->assertJsonPath('info.version', \CnA\Core\Application::VERSION)
            ->assertJsonStructure(['openapi', 'info', 'paths', 'components']);

        $docs = $this->get('/docs');
        $docs->assertOk()
            ->assertSee('OpenAPI 3.1')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function testAdminInteractiveFeatureToggleAndTracesEndpoints(): void
    {
        $toggle = $this->post('/admin/api/features/toggle', [
            'flag' => 'v3_beta_banner',
            'enabled' => true,
        ]);
        $toggle->assertOk()
            ->assertJsonPath('flag', 'v3_beta_banner')
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('status', 'updated');

        $traces = $this->get('/admin/api/traces');
        $traces->assertOk()->assertJsonStructure(['correlation_id', 'spans_count', 'spans']);

        $routes = $this->get('/admin/api/routes');
        $routes->assertOk()->assertJsonStructure(['total', 'routes']);

        $env = $this->get('/admin/api/environment');
        $env->assertOk()
            ->assertJsonPath('version', \CnA\Core\Application::VERSION)
            ->assertJsonStructure(['php_version', 'extensions', 'openssl', 'sqlite']);

        $sec = $this->get('/admin/api/security');
        $sec->assertOk()->assertJsonStructure(['status']);

        $cache = $this->post('/admin/api/cache/clear');
        $cache->assertOk()->assertJsonStructure(['cleared', 'timestamp', 'message']);
    }

    public function testContentNegotiatedHtmlErrorPageForBrowserRequests(): void
    {
        $res = $this->get('/nonexistent-v3-page', ['Accept' => 'text/html']);
        $res->assertNotFound()
            ->assertSee('HTTP 404')
            ->assertSee('Not Found');
    }
}
