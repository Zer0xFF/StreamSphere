<?php

use App\Livewire\XtreamLogViewer;
use App\Models\DeviceUser;
use App\Models\Provider;
use App\Models\User;
use App\Models\XtreamLog;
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

it('redirects m3u8 requests and logs media_redirect with username when XTREAM_PROXY_M3U8 is disabled', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => false]);

    $response = $this->get('/live/device_user/any_pass/12345.m3u8');

    $response->assertRedirect('http://portal.example.test:8080/live/upstream_user/upstream_pass/12345.m3u8');

    $log = XtreamLog::first();
    expect($log)->not->toBeNull()
        ->and($log->action_type)->toBe('media_redirect')
        ->and($log->device_username)->toBe('device_user')
        ->and($log->filename)->toBe('12345.m3u8')
        ->and($log->status)->toBe('success')
        ->and($log->http_status)->toBe(302);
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

    $log = XtreamLog::first();
    expect($log)->not->toBeNull()
        ->and($log->action_type)->toBe('m3u8_proxy')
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
    config(['xtream.proxy_m3u8' => true, 'xtream.proxy_m3u8_fallback_redirect' => false]);

    Http::fake([
        'http://portal.example.test:8080/live/upstream_user/upstream_pass/99999.m3u8' => Http::response('Forbidden', 403),
    ]);

    $response = $this->get('/live/device_user/any_pass/99999.m3u8');

    $response->assertStatus(403);

    $log = XtreamLog::first();
    expect($log)->not->toBeNull()
        ->and($log->action_type)->toBe('m3u8_proxy')
        ->and($log->status)->toBe('failed')
        ->and($log->http_status)->toBe(403)
        ->and($log->error_message)->toBe('Upstream returned HTTP 403');
});

it('logs upstream connection failures for m3u8 proxy attempts', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true, 'xtream.proxy_m3u8_fallback_redirect' => false]);

    Http::fake(function () {
        throw new ConnectionException('Connection timed out');
    });

    $response = $this->get('/live/device_user/any_pass/77777.m3u8');

    $response->assertStatus(502);

    $log = XtreamLog::first();
    expect($log)->not->toBeNull()
        ->and($log->action_type)->toBe('m3u8_proxy')
        ->and($log->status)->toBe('failed')
        ->and($log->http_status)->toBe(502)
        ->and($log->error_message)->toContain('Connection timed out');
});

it('falls back to redirect when m3u8 proxy fails and fallback is enabled', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true, 'xtream.proxy_m3u8_fallback_redirect' => true]);

    Http::fake([
        'http://portal.example.test:8080/live/upstream_user/upstream_pass/12345.m3u8' => Http::response('', 456),
    ]);

    $this->get('/live/device_user/any_pass/12345.m3u8')
        ->assertRedirect('http://portal.example.test:8080/live/upstream_user/upstream_pass/12345.m3u8');

    $log = XtreamLog::first();
    expect($log->action_type)->toBe('m3u8_proxy')
        ->and($log->status)->toBe('failed')
        ->and($log->http_status)->toBe(456)
        ->and($log->action_detail)->toBe('fallback_redirect');
});

it('falls back to redirect when m3u8 proxy connection fails and fallback is enabled', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true, 'xtream.proxy_m3u8_fallback_redirect' => true]);

    Http::fake(function () {
        throw new ConnectionException('Connection timed out');
    });

    $this->get('/live/device_user/any_pass/12345.m3u8')
        ->assertRedirect('http://portal.example.test:8080/live/upstream_user/upstream_pass/12345.m3u8');

    expect(XtreamLog::first()->action_detail)->toBe('fallback_redirect');
});

it('still redirects non-m3u8 streams and logs username when XTREAM_PROXY_M3U8 is enabled', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true]);

    Http::fake();

    $response = $this->get('/live/device_user/any_pass/12345.ts');

    $response->assertRedirect('http://portal.example.test:8080/live/upstream_user/upstream_pass/12345.ts');
    Http::assertNothingSent();

    $log = XtreamLog::first();
    expect($log)->not->toBeNull()
        ->and($log->action_type)->toBe('media_redirect')
        ->and($log->device_username)->toBe('device_user')
        ->and($log->filename)->toBe('12345.ts');
});

it('logs auth_failed when device username is unknown', function () {
    $this->get('/live/unknown_user/pass/12345.ts')->assertStatus(404);

    $log = XtreamLog::first();
    expect($log)->not->toBeNull()
        ->and($log->action_type)->toBe('auth_failed')
        ->and($log->status)->toBe('failed')
        ->and($log->device_username)->toBe('unknown_user')
        ->and($log->http_status)->toBe(404);
});

it('does not cache upstream player_api failures', function () {
    createProviderWithDevice();

    Http::fake([
        'http://portal.example.test:8080/player_api.php*' => Http::sequence()
            ->push('Server Error', 502)
            ->push(json_encode([['category_id' => '1', 'category_name' => 'News']]), 200),
    ]);

    $this->get('/player_api.php?username=device_user&password=x&action=get_live_categories')
        ->assertStatus(502);

    $this->get('/player_api.php?username=device_user&password=x&action=get_live_categories')
        ->assertOk()
        ->assertJson([['category_id' => '1', 'category_name' => 'News']]);
});

it('rewrites player_api user_info and server_info to this app and device credentials', function () {
    createProviderWithDevice();

    Http::fake([
        'http://portal.example.test:8080/player_api.php*' => Http::response(json_encode([
            'user_info' => [
                'username' => 'upstream_user',
                'password' => 'upstream_pass',
                'status' => 'Active',
            ],
            'server_info' => [
                'url' => 'portal.example.test',
                'port' => '8080',
                'https_port' => '443',
                'server_protocol' => 'http',
            ],
        ]), 200),
    ]);

    $response = $this->get('http://my-proxy.local:8000/player_api.php?username=device_user&password=device_pass');

    $response->assertOk()
        ->assertJsonPath('user_info.username', 'device_user')
        ->assertJsonPath('user_info.password', 'device_pass')
        ->assertJsonPath('user_info.status', 'Active')
        ->assertJsonPath('server_info.url', 'my-proxy.local')
        ->assertJsonPath('server_info.port', '8000')
        ->assertJsonPath('server_info.server_protocol', 'http');
});

it('redirects movie, series, unprefixed live, and timeshift URLs and logs device username', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true]);

    Http::fake();

    $this->get('/movie/device_user/any_pass/67890.mp4')
        ->assertRedirect('http://portal.example.test:8080/movie/upstream_user/upstream_pass/67890.mp4');

    $this->get('/series/device_user/any_pass/55555.mkv')
        ->assertRedirect('http://portal.example.test:8080/series/upstream_user/upstream_pass/55555.mkv');

    $this->get('/device_user/any_pass/12345.ts')
        ->assertRedirect('http://portal.example.test:8080/upstream_user/upstream_pass/12345.ts');

    $this->get('/timeshift/device_user/any_pass/60/2026-12-22:18-00/12345.ts')
        ->assertRedirect('http://portal.example.test:8080/timeshift/upstream_user/upstream_pass/60/2026-12-22:18-00/12345.ts');

    Http::assertNothingSent();

    expect(XtreamLog::where('action_type', 'media_redirect')->where('device_username', 'device_user')->count())->toBe(4);
    expect(XtreamLog::where('category', 'movie')->where('filename', '67890.mp4')->exists())->toBeTrue();
    expect(XtreamLog::where('category', 'series')->where('filename', '55555.mkv')->exists())->toBeTrue();
    expect(XtreamLog::where('category', 'timeshift')->where('filename', '12345.ts')->exists())->toBeTrue();
});

it('filters activity logs in the Livewire viewer', function () {
    [$provider] = createProviderWithDevice();

    XtreamLog::create([
        'action_type' => 'media_redirect',
        'provider_id' => $provider->id,
        'category' => 'live',
        'device_username' => 'alice',
        'filename' => 'ok_stream.ts',
        'status' => 'success',
        'http_status' => 302,
    ]);

    XtreamLog::create([
        'action_type' => 'm3u8_proxy',
        'provider_id' => $provider->id,
        'category' => 'live',
        'device_username' => 'bob',
        'filename' => 'broken_stream.m3u8',
        'status' => 'failed',
        'http_status' => 403,
        'error_message' => 'Upstream returned HTTP 403',
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/activity-logs')
        ->assertOk();

    Livewire::actingAs($user)
        ->test(XtreamLogViewer::class)
        ->set('status', 'failed')
        ->assertSee('broken_stream.m3u8')
        ->assertSee('bob')
        ->assertDontSee('ok_stream.ts');
});
