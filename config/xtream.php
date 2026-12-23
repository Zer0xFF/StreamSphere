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
    // On upstream failure (timeout, 4xx/5xx, e.g. 456 IP block), redirect the player directly to the provider.
    'proxy_m3u8_fallback_redirect' => filter_var(env('XTREAM_PROXY_M3U8_FALLBACK_REDIRECT', true), FILTER_VALIDATE_BOOLEAN),
    'rewrite_player_api_info' => filter_var(env('XTREAM_REWRITE_PLAYER_API_INFO', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Upstream HTTP Timeouts (seconds)
    |--------------------------------------------------------------------------
    */
    'api_timeout' => (int) env('XTREAM_API_TIMEOUT', 30),
    'epg_timeout' => (int) env('XTREAM_EPG_TIMEOUT', 60),
    'm3u8_timeout' => (int) env('XTREAM_M3U8_TIMEOUT', 15),

    /*
    |--------------------------------------------------------------------------
    | Cache Settings
    |--------------------------------------------------------------------------
    */
    'cache_ttl' => (int) env('XTREAM_CACHE_TTL', 3600),
    'epg_cache_ttl' => (int) env('XTREAM_EPG_CACHE_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    | Activity Logging
    |--------------------------------------------------------------------------
    |
    | log_mode: 'all' (log every attempt), 'failed' (failures only), or 'off'.
    | log_retention_days: number of days to keep rows before pruning (0 = keep forever).
    |
    */
    'log_mode' => env('XTREAM_LOG_MODE', 'all'),
    'log_retention_days' => (int) env('XTREAM_LOG_RETENTION_DAYS', 7),
];
