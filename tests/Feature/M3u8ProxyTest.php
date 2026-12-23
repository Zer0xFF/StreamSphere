<?php

use App\Models\DeviceUser;
use App\Models\Provider;
use Illuminate\Support\Facades\Http;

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
});

it('proxies m3u8 requests and rewrites relative URLs when enabled', function () {
    createProviderWithDevice();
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
});

it('still redirects non-m3u8 streams when XTREAM_PROXY_M3U8 is enabled', function () {
    createProviderWithDevice();
    config(['xtream.proxy_m3u8' => true]);

    Http::fake();

    $response = $this->get('/live/device_user/any_pass/12345.ts');

    $response->assertRedirect('http://portal.example.test:8080/live/upstream_user/upstream_pass/12345.ts');
    Http::assertNothingSent();
});
