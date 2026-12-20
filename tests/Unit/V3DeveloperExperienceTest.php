<?php

declare(strict_types=1);

namespace Tests\Unit;

use CnA\Ai\AiManager;
use CnA\Auth\AuthManager;
use CnA\Auth\Hasher;
use CnA\Auth\PersonalAccessTokenManager;
use CnA\Auth\SessionManager;
use CnA\Contracts\Exceptions\SecurityException;
use CnA\Core\Application;
use CnA\Core\Collection;
use CnA\Http\Client\HttpClient;
use CnA\Http\Client\HttpResponse;
use CnA\Http\OpenApi\OpenApiGenerator;
use CnA\Http\RedirectResponse;
use CnA\Http\Request;
use CnA\Http\Resources\JsonResource;
use CnA\Http\UploadedFile;
use CnA\Orm\Paginator;
use CnA\Routing\Attributes\Route as RouteAttr;
use CnA\Routing\Router;
use CnA\Routing\SignedUrl;
use CnA\Testing\TestCase;
use CnA\Validation\Validator;

class V3DeveloperExperienceTest extends TestCase
{
    public function testVersionIsThreeZeroZero(): void
    {
        $this->assertTrue(version_compare(Application::VERSION, '3.0.0', '>='));
    }

    public function testCollectionFluentTransformations(): void
    {
        $items = [
            ['id' => 1, 'role' => 'admin', 'score' => 90],
            ['id' => 2, 'role' => 'user', 'score' => 50],
            ['id' => 3, 'role' => 'admin', 'score' => 80],
        ];

        $col = collect($items);
        $this->assertEquals(3, $col->count());
        $this->assertEquals(220, $col->sum('score'));

        $admins = $col->filter(fn($i) => $i['role'] === 'admin')->pluck('id')->values()->all();
        $this->assertEquals([1, 3], $admins);

        $grouped = $col->groupBy('role');
        $this->assertEquals(2, $grouped['admin']->count());
        $this->assertEquals(1, $grouped['user']->count());
    }

    public function testValidatorExpandedRulesWildcardsAndClosures(): void
    {
        $v = Validator::make([
            'website' => 'https://cna.dev',
            'id' => '550e8400-e29b-41d4-a716-446655440000',
            'slug' => 'cna-v3_release',
            'payload' => '{"ok":true}',
            'release_date' => '2026-12-20',
            'score' => 85,
            'notes' => null,
            'items' => [
                ['sku' => 'A1', 'qty' => 2],
                ['sku' => 'B2', 'qty' => 5],
            ],
        ], [
            'website' => 'required|url',
            'id' => 'required|uuid',
            'slug' => 'required|alpha_dash',
            'payload' => 'required|json',
            'release_date' => 'required|date_format:Y-m-d',
            'score' => 'required|between:1,100',
            'notes' => 'nullable|string',
            'missing_optional' => 'sometimes|string',
            'items.*.sku' => 'required|string',
            'items.*.qty' => ['required', 'integer', fn($attr, $val, $fail) => $val < 1 ? $fail('Must be positive') : null],
        ]);

        $this->assertTrue($v->passes(), 'Expanded validator rules should pass: ' . json_encode($v->errors()));

        $bad = Validator::make([
            'items' => [['qty' => 0]],
            'website' => 'not-a-url',
        ], [
            'website' => 'required|url',
            'items.*.qty' => ['required', fn($attr, $val, $fail) => $val < 1 ? $fail('Must be positive') : null],
        ]);
        $this->assertTrue($bad->fails());
        $this->assertTrue(isset($bad->errors()['website']));
        $this->assertTrue(isset($bad->errors()['items.0.qty']));
    }

    public function testUploadedFileValidationAndSafeStorage(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'cna_up_');
        file_put_contents($tmpFile, 'hello world');
        $targetRoot = sys_get_temp_dir() . '/cna_uploads_' . uniqid();

        $file = new UploadedFile($tmpFile, '../../avatar.txt', 'text/plain', 11, UPLOAD_ERR_OK, true);
        $this->assertTrue($file->isValid());
        $this->assertEquals('avatar.txt', $file->getClientOriginalName());
        $this->assertEquals('txt', $file->extension());

        $stored = $file->store('avatars', $targetRoot);
        $this->assertTrue(str_starts_with($stored, 'avatars/'));
        $this->assertTrue(file_exists($targetRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $stored)));

        // Path traversal destination must throw SecurityException
        $caught = false;
        try {
            $file->storeAs('../escape', 'evil.txt', $targetRoot);
        } catch (SecurityException) {
            $caught = true;
        }
        $this->assertTrue($caught, 'UploadedFile must block path traversal in destination.');

        @unlink($tmpFile);
        @unlink($targetRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $stored));
        @rmdir($targetRoot . DIRECTORY_SEPARATOR . 'avatars');
        @rmdir($targetRoot);
    }

    public function testSessionManagerFlashAndCsrfRotation(): void
    {
        $session = new SessionManager();
        $session->start();
        $oldId = $session->id();
        $oldToken = $session->token();

        $session->put('theme', 'dark');
        $session->flash('status', 'Saved!');
        $this->assertEquals('dark', $session->get('theme'));
        $this->assertEquals('Saved!', $session->get('status'));

        $session->ageFlashData();
        $this->assertEquals('Saved!', $session->get('status'));
        $session->ageFlashData();
        $this->assertNull($session->get('status'));

        $newId = $session->regenerate();
        $newToken = $session->regenerateToken();
        $this->assertTrue($newId !== $oldId);
        $this->assertTrue($newToken !== $oldToken);
    }

    public function testPersonalAccessTokensAndAuthManager(): void
    {
        $pat = new PersonalAccessTokenManager();
        $auth = new AuthManager(new Hasher(), null, new SessionManager(), $pat);

        $issued = $auth->createToken(42, 'cli-deploy', ['orders:read']);
        $req = new Request('GET', '/api/orders', ['Authorization' => 'Bearer ' . $issued['plain_text_token']]);

        $user = $auth->authenticate($req);
        $this->assertEquals(42, $user->id);
        $this->assertTrue($auth->tokenCan('orders:read'));
        $this->assertFalse($auth->tokenCan('orders:delete'));

        $pat->revoke($issued['token_id']);
        $auth->reset();
        $this->assertNull($pat->verifyToken($issued['plain_text_token']));
    }

    public function testRouterApiResourceAttributesFallbackAndSignedUrls(): void
    {
        $router = new Router();
        $router->apiResource('products', \stdClass::class);
        $this->assertEquals('/products/99', $router->route('products.show', ['product' => 99]));

        $controller = new class {
            #[RouteAttr('/v3/ping', methods: ['GET'], name: 'v3.ping')]
            public function ping(): array
            {
                return ['pong' => true];
            }
        };

        $router->registerControllerAttributes(get_class($controller));
        $res = $router->dispatch(new Request('GET', '/v3/ping'));
        $this->assertEquals(200, $res->getStatusCode());
        $this->assertTrue(str_contains($res->getBody(), '"pong":true'));

        $router->fallback(fn() => ['fallback' => true]);
        $fb = $router->dispatch(new Request('GET', '/does-not-exist'));
        $this->assertTrue(str_contains($fb->getBody(), '"fallback":true'));

        $signed = SignedUrl::temporarySigned('https://cna.dev/verify?user=7', 300, 'secret-key');
        $this->assertTrue(SignedUrl::hasValidSignature($signed, 'secret-key'));
        $this->assertFalse(SignedUrl::hasValidSignature($signed . '&tamper=1', 'secret-key'));
    }

    public function testPaginatorAndJsonResource(): void
    {
        $paginator = new Paginator([['id' => 1], ['id' => 2]], 25, 10, 1, '/api/items');
        $arr = $paginator->toArray();
        $this->assertEquals(25, $arr['meta']['total']);
        $this->assertEquals(3, $arr['meta']['last_page']);
        $this->assertTrue($arr['meta']['has_more']);
        $this->assertEquals('/api/items?page=2', $arr['links']['next']);

        $resource = new class(['id' => 7, 'name' => 'Widget']) extends JsonResource {
            public function toArray(): array
            {
                return ['id' => $this->resource['id'], 'title' => $this->resource['name']];
            }
        };
        $this->assertEquals(['id' => 7, 'title' => 'Widget'], $resource->toArray());
    }

    public function testHttpClientFakingAndSsrfGuard(): void
    {
        HttpClient::fake([
            'api.example.com' => new HttpResponse(201, '{"created":true}', ['X-Test' => 'ok']),
        ]);

        $res = HttpClient::make()
            ->withToken('tok_123')
            ->post('https://api.example.com/webhooks', ['event' => 'order.paid']);

        $this->assertEquals(201, $res->status());
        $this->assertTrue($res->ok());
        $this->assertEquals(true, $res->json('created'));
        $this->assertCount(1, HttpClient::recorded());

        // SSRF protection blocks loopback metadata even with fakes active
        $blocked = false;
        try {
            HttpClient::make()->preventSsrf()->get('http://169.254.169.254/latest/meta-data/');
        } catch (SecurityException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'HttpClient::preventSsrf() must block metadata IPs.');

        HttpClient::clearFakes();
    }

    public function testRealAiProvidersWithFakedHttpAndStructuredOutput(): void
    {
        HttpClient::fake([
            'api.openai.com' => [
                'model' => 'gpt-4o-mini',
                'choices' => [['message' => ['content' => '{"summary":"Order approved","priority":"high"}']]],
                'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 8, 'total_tokens' => 20],
            ],
            'generativelanguage.googleapis.com' => [
                'candidates' => [['content' => ['parts' => [['text' => 'Hello from Gemini']]]]],
                'usageMetadata' => ['promptTokenCount' => 5, 'candidatesTokenCount' => 4, 'totalTokenCount' => 9],
            ],
        ]);

        $ai = new AiManager([
            'providers' => [
                'openai' => ['api_key' => 'sk-test', 'model' => 'gpt-4o-mini'],
                'gemini' => ['api_key' => 'gm-test', 'model' => 'gemini-2.5-flash'],
            ],
        ], 'openai');

        $structured = $ai->structured([['role' => 'user', 'content' => 'Summarize order']]);
        $this->assertEquals('Order approved', $structured['summary']);
        $this->assertEquals('high', $structured['priority']);

        $gemini = $ai->provider('gemini')->chat([['role' => 'user', 'content' => 'Hi']]);
        $this->assertEquals('Hello from Gemini', $gemini['content']);

        HttpClient::clearFakes();
    }

    public function testOpenApiGeneratorOutputsValid31Spec(): void
    {
        $router = new Router();
        $router->get('/api/orders/{id}', fn() => [])->name('orders.show')->middleware('auth');
        $router->post('/api/orders', fn() => [])->name('orders.store');

        $gen = new OpenApiGenerator($router, 'Test API', '3.0.0');
        $spec = $gen->generate();

        $this->assertEquals('3.1.0', $spec['openapi']);
        $this->assertTrue(isset($spec['paths']['/api/orders/{id}']['get']));
        $this->assertTrue(isset($spec['paths']['/api/orders']['post']['requestBody']));
        $this->assertTrue(str_contains($gen->renderDocsHtml(), 'OpenAPI 3.1'));
    }

    public function testRedirectResponseAndHelpers(): void
    {
        $res = redirect('/dashboard');
        $this->assertTrue($res instanceof RedirectResponse);
        $this->assertEquals(302, $res->getStatusCode());
        $this->assertEquals('/dashboard', $res->getHeaderLine('Location'));

        // v3.0.1 Security: CWE-601 Open Redirect & CRLF protection
        $this->assertTrue(RedirectResponse::isSafeRedirectUrl('/orders'));
        $this->assertTrue(RedirectResponse::isSafeRedirectUrl('https://app.cna.dev/orders', 'app.cna.dev'));
        $this->assertFalse(RedirectResponse::isSafeRedirectUrl('https://evil.com/phish', 'app.cna.dev'));
        $this->assertFalse(RedirectResponse::isSafeRedirectUrl('//evil.com/phish', 'app.cna.dev'));
        $this->assertFalse(RedirectResponse::isSafeRedirectUrl('javascript:alert(1)'));

        $crlfBlocked = false;
        try {
            new RedirectResponse("/ok\r\nSet-Cookie: evil=1");
        } catch (SecurityException) {
            $crlfBlocked = true;
        }
        $this->assertTrue($crlfBlocked, 'RedirectResponse must block CRLF injection.');

        // v3.0.1 Security: HttpClient blocks non-canonical and dangerous schemes
        $schemeBlocked = false;
        try {
            HttpClient::make()->get('file:///etc/passwd');
        } catch (SecurityException) {
            $schemeBlocked = true;
        }
        $this->assertTrue($schemeBlocked, 'HttpClient must block file:// scheme.');

        $mixedBlocked = false;
        try {
            HttpClient::make()->get('hTtPs://example.com/api');
        } catch (SecurityException) {
            $mixedBlocked = true;
        }
        $this->assertTrue($mixedBlocked, 'HttpClient must reject mixed-case schemes (GHSA-f6gg-rchx-xw8j).');

        // v3.0.1 Security: Hardened session cookie flags
        $sess = new SessionManager();
        $sess->start();
        $cookie = $sess->cookieHeader(true, 'Lax');
        $this->assertTrue(str_contains($cookie, 'HttpOnly'));
        $this->assertTrue(str_contains($cookie, 'Secure'));
        $this->assertTrue(str_contains($cookie, 'SameSite=Lax'));
    }
}
