<?php

use App\Services\M3u8Rewriter;

it('rewrites relative segment, playlist, and tag URIs to absolute URLs', function () {
    $playlist = implode("\n", [
        '#EXTM3U',
        '#EXT-X-VERSION:3',
        '#EXT-X-KEY:METHOD=AES-128,URI="keys/enc.key"',
        '#EXT-X-MAP:URI="/init/header.mp4"',
        '#EXTINF:6.0,',
        'segment_001.ts',
        '#EXTINF:6.0,',
        '/hls/token123/segment_002.ts?foo=bar',
        '#EXTINF:6.0,',
        '../alt/segment_003.ts',
        '#EXTINF:6.0,',
        '//cdn.example.net/live/segment_004.ts',
        '#EXTINF:6.0,',
        'https://already.absolute.test/segment_005.ts',
    ]);

    $rewriter = new M3u8Rewriter();
    $result = $rewriter->rewrite($playlist, 'http://edge01.provider.test:8080/live/stream/index.m3u8?token=abc');

    expect($result)->toBe(implode("\n", [
        '#EXTM3U',
        '#EXT-X-VERSION:3',
        '#EXT-X-KEY:METHOD=AES-128,URI="http://edge01.provider.test:8080/live/stream/keys/enc.key"',
        '#EXT-X-MAP:URI="http://edge01.provider.test:8080/init/header.mp4"',
        '#EXTINF:6.0,',
        'http://edge01.provider.test:8080/live/stream/segment_001.ts',
        '#EXTINF:6.0,',
        'http://edge01.provider.test:8080/hls/token123/segment_002.ts?foo=bar',
        '#EXTINF:6.0,',
        'http://edge01.provider.test:8080/live/alt/segment_003.ts',
        '#EXTINF:6.0,',
        'http://cdn.example.net/live/segment_004.ts',
        '#EXTINF:6.0,',
        'https://already.absolute.test/segment_005.ts',
    ]));
});

it('preserves CRLF line endings', function () {
    $playlist = "#EXTM3U\r\n#EXTINF:4.0,\r\nseg1.ts\r\n";

    $rewriter = new M3u8Rewriter();
    $result = $rewriter->rewrite($playlist, 'https://edge.test/live/123.m3u8');

    expect($result)->toBe("#EXTM3U\r\n#EXTINF:4.0,\r\nhttps://edge.test/live/seg1.ts\r\n");
});

it('leaves non-m3u8 payloads untouched', function () {
    $body = '<html><body>Error</body></html>';

    $rewriter = new M3u8Rewriter();
    expect($rewriter->rewrite($body, 'https://edge.test/live/123.m3u8'))->toBe($body);
});
