<?php

declare(strict_types=1);

namespace Tests\Unit;

use CnA\Core\Facades\AI;
use CnA\Core\Facades\Http;
use CnA\Core\Facades\Route;
use CnA\Core\Support\Arr;
use CnA\Core\Support\Str;
use CnA\Testing\TestCase;

class V4FacadesAndSupportTest extends TestCase
{
    public function testStrAndArrUtilities(): void
    {
        $this->assertEquals('cna-framework-v4', Str::slug('CnA Framework v4!'));
        $this->assertEquals('OrderItemController', Str::studly('order_item-controller'));
        $this->assertEquals('orderItemController', Str::camel('order_item-controller'));
        $this->assertEquals('order_item', Str::snake('OrderItem'));
        $this->assertEquals('order-item', Str::kebab('OrderItem'));
        $this->assertEquals(36, strlen(Str::uuid()));
        $this->assertEquals(20, strlen(Str::random(20)));
        $this->assertEquals('al********@cna.dev', Str::mask('alanshaju2@cna.dev', '*', 2, 8));
        $this->assertTrue(Str::contains('CnA v4.0', 'v4'));

        $data = ['user' => ['profile' => ['name' => 'Alan', 'role' => 'admin']]];
        $this->assertEquals('Alan', Arr::get($data, 'user.profile.name'));
        $this->assertTrue(Arr::has($data, 'user.profile.role'));
        Arr::set($data, 'user.profile.active', true);
        $this->assertTrue(Arr::get($data, 'user.profile.active'));
        $this->assertEquals(['a' => 1], Arr::only(['a' => 1, 'b' => 2], ['a']));
        $this->assertEquals(['b' => 2], Arr::except(['a' => 1, 'b' => 2], ['a']));
    }

    public function testLaravelStyleHelpersRetryTapBlankFilled(): void
    {
        $attempts = 0;
        $val = retry(3, function ($n) use (&$attempts) {
            $attempts = $n;
            if ($n < 2) {
                throw new \RuntimeException('transient');
            }
            return 'ok';
        });
        $this->assertEquals('ok', $val);
        $this->assertEquals(2, $attempts);

        $tapped = tap(['a' => 1], fn($x) => null);
        $this->assertEquals(['a' => 1], $tapped);
        $this->assertTrue(blank('   '));
        $this->assertTrue(blank(null));
        $this->assertFalse(blank(0));
        $this->assertTrue(filled('CnA'));
    }

    public function testFacadesHttpRouteAndAi(): void
    {
        Http::fake(['api.cna.dev' => ['ok' => true]]);
        $res = Http::withToken('tok')->get('https://api.cna.dev/ping');
        $this->assertEquals(true, $res->json('ok'));
        Http::clearFakes();

        $app = $this->createApplication();
        $this->assertTrue(is_array(Route::getRoutes()));
        $this->assertNotNull(AI::chatbot('website'));
        $this->assertEquals('4.0.0', AI::mcp()->handleRequest(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])['result']['serverInfo']['version']);
    }
}
