<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Services\Downloader\Aria2Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Aria2RpcSecretTest extends TestCase
{
    use RefreshDatabase;

    public function test_rpc_secret_is_generated_once_and_persisted(): void
    {
        $service = new Aria2Service;

        $secret = $service->rpcSecret();

        $this->assertGreaterThanOrEqual(32, strlen($secret));
        $this->assertSame($secret, $service->rpcSecret());
        $this->assertSame($secret, AppSetting::get('aria2_rpc_secret'));
    }

    public function test_rpc_requests_carry_the_secret_token(): void
    {
        Http::fake(['127.0.0.1:6800/*' => Http::response(['result' => ['version' => '1.37.0']])]);
        $service = new Aria2Service;

        $this->assertTrue($service->ping());

        Http::assertSent(fn (Request $request): bool => $request['method'] === 'aria2.getVersion'
            && $request['params'] === ['token:'.$service->rpcSecret()]);
    }
}
