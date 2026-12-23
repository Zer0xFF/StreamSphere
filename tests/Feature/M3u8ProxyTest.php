<?php

use App\Livewire\M3u8ProxyLogViewer;
use App\Models\DeviceUser;
use App\Models\M3u8ProxyLog;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function createProviderWithDevice(): array
{
    $provider = Provider::create([
        'name' => 'Test Provider',
        'portal_url' => 'http://portal.example.test:8080',
        'username' => 'upstream_user',
        'password' => 'upstream_pass',
    ]);

    $device = DeviceUser::create([
        'username' => 'device_user',
        'provider_id' => $provider->id,
    ]);

    return [$provider, $device];
}

it('redirects m3u8 requests when XTREAM_PROXY_M3U8 is disabled', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => false]);

    $response = $this->get('/live/device_user/any_pass/12345.m3u8');

    $response->assertRedirect('http://portal.example.test:8080/live/upstream_user/upstream_pass/12345.m3u8');
    expect(M3u8ProxyLog::count())->toBe(0);
});

it('proxies m3u8 requests, rewrites relative URLs, and logs success when enabled', function () {
    [$provider] = createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true]);

    Http::fake([
        'http://portal.example.test:8080/live/upstream_user/upstream_pass/12345.m3u8' => Http::response(
            "#EXTM3U\n#EXTINF:6.0,\n/hls/seg1.ts\n#EXTINF:6.0,\nseg2.ts\n",
            200,
            ['Content-Type' => 'application/vnd.apple.mpegurl']
        ),
    ]);

    $response = $this->get('/live/device_user/any_pass/12345.m3u8');

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/vnd.apple.mpegurl');
    $response->assertHeader('Access-Control-Allow-Origin', '*');
    expect($response->getContent())->toBe(
        "#EXTM3U\n#EXTINF:6.0,\nhttp://portal.example.test:8080/hls/seg1.ts\n#EXTINF:6.0,\nhttp://portal.example.test:8080/live/upstream_user/upstream_pass/seg2.ts\n"
    );

    $log = M3u8ProxyLog::first();
    expect($log)->not->toBeNull()
        ->and($log->provider_id)->toBe($provider->id)
        ->and($log->category)->toBe('live')
        ->and($log->device_username)->toBe('device_user')
        ->and($log->filename)->toBe('12345.m3u8')
        ->and($log->status)->toBe('success')
        ->and($log->http_status)->toBe(200)
        ->and($log->rewritten)->toBeTrue()
        ->and($log->effective_host)->toBe('portal.example.test:8080');
});

it('logs upstream HTTP failures for m3u8 proxy attempts', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true]);

    Http::fake([
        'http://portal.example.test:8080/live/upstream_user/upstream_pass/99999.m3u8' => Http::response('Forbidden', 403),
    ]);

    $response = $this->get('/live/device_user/any_pass/99999.m3u8');

    $response->assertStatus(403);

    $log = M3u8ProxyLog::first();
    expect($log)->not->toBeNull()
        ->and($log->status)->toBe('failed')
        ->and($log->http_status)->toBe(403)
        ->and($log->error_message)->toBe('Upstream returned HTTP 403');
});

it('logs upstream connection failures for m3u8 proxy attempts', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true]);

    Http::fake(function () {
        throw new ConnectionException('Connection timed out');
    });

    $response = $this->get('/live/device_user/any_pass/77777.m3u8');

    $response->assertStatus(502);

    $log = M3u8ProxyLog::first();
    expect($log)->not->toBeNull()
        ->and($log->status)->toBe('failed')
        ->and($log->http_status)->toBe(502)
        ->and($log->error_message)->toContain('Connection timed out');
});

it('still redirects non-m3u8 streams when XTREAM_PROXY_M3U8 is enabled', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true]);

    Http::fake();

    $response = $this->get('/live/device_user/any_pass/12345.ts');

    $response->assertRedirect('http://portal.example.test:8080/live/upstream_user/upstream_pass/12345.ts');
    Http::assertNothingSent();
    expect(M3u8ProxyLog::count())->toBe(0);
});

it('filters m3u8 proxy logs in the Livewire viewer', function () {
    [$provider] = createProviderWithDevice();

    M3u8ProxyLog::create([
        'provider_id' => $provider->id,
        'category' => 'live',
        'device_username' => 'device_user',
        'filename' => 'ok_stream.m3u8',
        'status' => 'success',
        'http_status' => 200,
        'rewritten' => true,
    ]);

    M3u8ProxyLog::create([
        'provider_id' => $provider->id,
        'category' => 'live',
        'device_username' => 'device_user',
        'filename' => 'broken_stream.m3u8',
        'status' => 'failed',
        'http_status' => 403,
        'rewritten' => false,
        'error_message' => 'Upstream returned HTTP 403',
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/m3u8-logs')
        ->assertOk();

    Livewire::actingAs($user)
        ->test(M3u8ProxyLogViewer::class)
        ->set('status', 'failed')
        ->assertSee('broken_stream.m3u8')
        ->assertDontSee('ok_stream.m3u8');
});
