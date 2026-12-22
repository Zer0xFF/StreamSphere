<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Experimental M3U8 Playlist Proxy
    |--------------------------------------------------------------------------
    |
    | When enabled, requests for .m3u8 playlists are fetched by this app and
    | returned with relative segment/metadata URIs rewritten to absolute URLs,
    | while media streams (.ts, .mp4, etc.) continue to redirect directly.
    |
    */
    'proxy_m3u8' => filter_var(env('XTREAM_PROXY_M3U8', false), FILTER_VALIDATE_BOOLEAN),
];
