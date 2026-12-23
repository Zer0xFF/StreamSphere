<?php

namespace App\Http\Controllers;

use App\Models\CategoryAction;
use App\Models\Provider;
use App\Services\M3u8Rewriter;
use App\Services\XtreamActivityLogger;
use App\Services\XtreamCacheService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class XtreamCodeController extends Controller
{
    public function __construct(
        private readonly XtreamCacheService $cacheService,
        private readonly XtreamActivityLogger $activityLogger,
        private readonly M3u8Rewriter $m3u8Rewriter,
    ) {
    }

    public function PlayerApi(Request $request)
    {
        $startedAt = microtime(true);
        Log::info('Request to /player_api.php:', $request->except(['password']));
        set_time_limit(60);
        ini_set('memory_limit', '512M');

        $action = (string) $request->input('action', '');
        $username = (string) $request->input('username', 'default');

        /** @var Provider $provider */
        $provider = $request->get('provider');
        $queryParams = $request->except(['username', 'password', 'action', 'provider']);

        $result = $this->cacheService->fetchPlayerApi($provider, $action, $queryParams);

        if (! $result['ok']) {
            $this->activityLogger->record('player_api', 'failed', [
                'provider_id' => $provider->id,
                'device_username' => $username,
                'action_detail' => $action !== '' ? $action : 'account_info',
                'http_status' => $result['status'],
                'duration_ms' => $this->elapsedMs($startedAt),
                'effective_host' => $this->activityLogger->extractHost($provider->portal_url),
                'cache_hit' => false,
                'error_message' => $result['error'],
            ], $request);

            return response($result['body'] ?: 'Upstream Player API error', $result['status'])
                ->header('Content-Type', 'application/json');
        }

        $responseBody = $result['body'];
        $shouldFilterCategories = $action !== '' && ! preg_match('/_info$/', $action);

        $this->activityLogger->record('player_api', 'success', [
            'provider_id' => $provider->id,
            'device_username' => $username,
            'action_detail' => $action !== '' ? $action : 'account_info',
            'http_status' => $result['status'],
            'duration_ms' => $this->elapsedMs($startedAt),
            'effective_host' => $this->activityLogger->extractHost($provider->portal_url),
            'cache_hit' => $result['cache_hit'],
        ], $request);

        if (! $shouldFilterCategories) {
            if ($action === '') {
                $responseBody = $this->rewritePlayerApiInfo($request, $responseBody);
            }

            return response($responseBody, 200)->header('Content-Type', 'application/json');
        }

        $jsonReturn = json_decode($responseBody, true);

        if (! is_array($jsonReturn)) {
            return response($responseBody, 200)->header('Content-Type', 'application/json');
        }

        $categoriesAction = CategoryAction::where('action', str_replace(['get_', '_streams', '_categories'], '', $action))
            ->where('provider_id', $provider->id)
            ->pluck('category_id')
            ->toArray();

        if (! empty($categoriesAction)) {
            $hiddenCategories = array_flip($categoriesAction);
            $jsonReturn = array_values(array_filter($jsonReturn, function ($item) use ($hiddenCategories) {
                $categoryId = is_array($item) ? ($item['category_id'] ?? null) : null;

                return $categoryId === null || ! isset($hiddenCategories[$categoryId]);
            }));
        }

        return response()->json($jsonReturn);
    }

    public function clearCache(Request $request)
    {
        $startedAt = microtime(true);
        $this->cacheService->clearAll();

        $this->activityLogger->record('clear_cache', 'success', [
            'action_detail' => 'cache_flush',
            'http_status' => 200,
            'duration_ms' => $this->elapsedMs($startedAt),
        ], $request);

        return ['CACHE' => 'CLEARED'];
    }

    public function getEPG(Request $request)
    {
        $startedAt = microtime(true);
        /** @var Provider $provider */
        $provider = $request->get('provider');
        $username = (string) $request->query('username', 'default');

        ini_set('memory_limit', '512M');

        $result = $this->cacheService->fetchEpgFile($provider);

        if (! $result['ok']) {
            $this->activityLogger->record('epg', 'failed', [
                'provider_id' => $provider->id,
                'device_username' => $username,
                'action_detail' => 'xmltv.php',
                'http_status' => $result['status'],
                'duration_ms' => $this->elapsedMs($startedAt),
                'effective_host' => $this->activityLogger->extractHost($provider->portal_url),
                'cache_hit' => false,
                'error_message' => $result['error'],
            ], $request);

            return response('Upstream EPG unavailable', $result['status']);
        }

        $this->activityLogger->record('epg', 'success', [
            'provider_id' => $provider->id,
            'device_username' => $username,
            'action_detail' => 'xmltv.php',
            'http_status' => $result['status'],
            'duration_ms' => $this->elapsedMs($startedAt),
            'effective_host' => $this->activityLogger->extractHost($provider->portal_url),
            'cache_hit' => $result['cache_hit'],
        ], $request);

        return response()->file($result['path'], [
            'Content-Type' => 'application/xml; charset=utf-8',
        ]);
    }

    public function redirectToExternal(Request $request, $category, $username, $password, $filename)
    {
        /** @var Provider $provider */
        $provider = $request->get('provider');
        $portalUrl = rtrim($provider->portal_url, '/');
        $targetUrl = "{$portalUrl}/{$category}/{$provider->username}/{$provider->password}/{$filename}";

        return $this->handleMediaRequest($request, $provider, $category, $username, $filename, $targetUrl);
    }

    public function redirectUnprefixedLive(Request $request, $username, $password, $filename)
    {
        /** @var Provider $provider */
        $provider = $request->get('provider');
        $portalUrl = rtrim($provider->portal_url, '/');
        $targetUrl = "{$portalUrl}/{$provider->username}/{$provider->password}/{$filename}";

        return $this->handleMediaRequest($request, $provider, 'live', $username, $filename, $targetUrl);
    }

    public function redirectTimeshift(Request $request, $username, $password, $duration, $start, $filename)
    {
        /** @var Provider $provider */
        $provider = $request->get('provider');
        $portalUrl = rtrim($provider->portal_url, '/');
        $targetUrl = "{$portalUrl}/timeshift/{$provider->username}/{$provider->password}/{$duration}/{$start}/{$filename}";

        return $this->handleMediaRequest($request, $provider, 'timeshift', $username, $filename, $targetUrl);
    }

    private function handleMediaRequest(
        Request $request,
        Provider $provider,
        string $category,
        string $username,
        string $filename,
        string $targetUrl
    ) {
        if ($queryString = $request->getQueryString()) {
            $targetUrl .= "?{$queryString}";
        }

        if ($this->shouldProxyM3u8($filename)) {
            return $this->proxyM3u8($request, $provider, $category, $username, $filename, $targetUrl);
        }

        $this->activityLogger->record('media_redirect', 'success', [
            'provider_id' => $provider->id,
            'category' => $category,
            'device_username' => $username,
            'filename' => $filename,
            'http_status' => 302,
            'effective_host' => $this->activityLogger->extractHost($targetUrl),
        ], $request);

        return redirect()->away($targetUrl);
    }

    private function shouldFallbackToRedirect(): bool
    {
        return (bool) config('xtream.proxy_m3u8_fallback_redirect', true);
    }

    private function shouldProxyM3u8(string $filename): bool
    {
        return (bool) config('xtream.proxy_m3u8', false)
            && str_ends_with(strtolower($filename), '.m3u8');
    }

    private function proxyM3u8(
        Request $request,
        Provider $provider,
        string $category,
        string $deviceUsername,
        string $filename,
        string $targetUrl
    ) {
        $startedAt = microtime(true);
        $http = Http::timeout((int) config('xtream.m3u8_timeout', 15));

        if ($userAgent = $request->userAgent()) {
            $http = $http->withUserAgent($userAgent);
        }

        try {
            $response = $http->get($targetUrl);
        } catch (ConnectionException $e) {
            Log::warning('Failed to fetch upstream M3U8 playlist', [
                'error' => $e->getMessage(),
            ]);

            $this->activityLogger->record('m3u8_proxy', 'failed', [
                'provider_id' => $provider->id,
                'category' => $category,
                'device_username' => $deviceUsername,
                'filename' => $filename,
                'http_status' => 502,
                'duration_ms' => $this->elapsedMs($startedAt),
                'effective_host' => $this->activityLogger->extractHost($targetUrl),
                'rewritten' => false,
                'action_detail' => $this->shouldFallbackToRedirect() ? 'fallback_redirect' : null,
                'error_message' => $e->getMessage(),
            ], $request);

            if ($this->shouldFallbackToRedirect()) {
                return redirect()->away($targetUrl);
            }

            return response('Upstream M3U8 unavailable', 502);
        }

        $effectiveUri = (string) ($response->effectiveUri() ?? '');
        $baseUrl = $effectiveUri !== '' ? $effectiveUri : $targetUrl;
        $effectiveHost = $this->activityLogger->extractHost($baseUrl);

        if (! $response->successful()) {
            Log::warning('Upstream M3U8 playlist returned non-success status', [
                'status' => $response->status(),
            ]);

            $this->activityLogger->record('m3u8_proxy', 'failed', [
                'provider_id' => $provider->id,
                'category' => $category,
                'device_username' => $deviceUsername,
                'filename' => $filename,
                'http_status' => $response->status(),
                'duration_ms' => $this->elapsedMs($startedAt),
                'effective_host' => $effectiveHost,
                'rewritten' => false,
                'action_detail' => $this->shouldFallbackToRedirect() ? 'fallback_redirect' : null,
                'error_message' => "Upstream returned HTTP {$response->status()}",
            ], $request);

            if ($this->shouldFallbackToRedirect()) {
                return redirect()->away($targetUrl);
            }

            return response($response->body(), $response->status());
        }

        $body = $response->body();
        $isM3u8 = str_starts_with(ltrim($body, "\xEF\xBB\xBF \t\r\n"), '#EXTM3U');
        $rewrittenBody = $this->m3u8Rewriter->rewrite($body, $baseUrl);

        $this->activityLogger->record('m3u8_proxy', 'success', [
            'provider_id' => $provider->id,
            'category' => $category,
            'device_username' => $deviceUsername,
            'filename' => $filename,
            'http_status' => $response->status(),
            'duration_ms' => $this->elapsedMs($startedAt),
            'effective_host' => $effectiveHost,
            'rewritten' => $isM3u8,
        ], $request);

        $contentType = $response->header('Content-Type') ?: 'application/vnd.apple.mpegurl';

        return response($rewrittenBody, $response->status())
            ->header('Content-Type', $contentType)
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function refreshCategories(Request $request)
    {
        $startedAt = microtime(true);
        Log::info('Request to /refreshCategories', $request->except(['password']));
        set_time_limit(300);

        $username = (string) $request->query('username', 'default');
        /** @var Provider $provider */
        $provider = $request->get('provider');
        $queryParams = $request->except(['username', 'password', 'action', 'provider']);

        $failures = [];

        foreach (['get_vod_categories', 'get_series_categories', 'get_live_categories'] as $action) {
            $result = $this->cacheService->fetchPlayerApi($provider, $action, $queryParams, forceRefresh: true);

            if (! $result['ok']) {
                $failures[] = "{$action}: {$result['error']}";
                continue;
            }

            $jsonReturn = json_decode($result['body'], true);

            if (! is_array($jsonReturn)) {
                continue;
            }

            $normalizedAction = str_replace(['get_', '_categories'], '', $action);
            foreach ($jsonReturn as $category) {
                if (! is_array($category) || ! isset($category['category_id'], $category['category_name'])) {
                    continue;
                }

                CategoryAction::withoutGlobalScope('hidden')->updateOrCreate(
                    [
                        'provider_id' => $provider->id,
                        'category_id' => $category['category_id'],
                        'action' => $normalizedAction,
                    ],
                    [
                        'category_name' => $category['category_name'],
                    ]
                );
            }
        }

        $this->activityLogger->record('refresh_categories', empty($failures) ? 'success' : 'failed', [
            'provider_id' => $provider->id,
            'device_username' => $username,
            'action_detail' => 'vod,series,live',
            'http_status' => empty($failures) ? 200 : 502,
            'duration_ms' => $this->elapsedMs($startedAt),
            'effective_host' => $this->activityLogger->extractHost($provider->portal_url),
            'error_message' => empty($failures) ? null : implode('; ', $failures),
        ], $request);

        return response()->json(['DONE' => '0']);
    }

    private function rewritePlayerApiInfo(Request $request, string $responseBody): string
    {
        if (! config('xtream.rewrite_player_api_info', true)) {
            return $responseBody;
        }

        $decoded = json_decode($responseBody, true);

        if (! is_array($decoded)) {
            return $responseBody;
        }

        $changed = false;

        if (isset($decoded['user_info']) && is_array($decoded['user_info'])) {
            if ($request->filled('username')) {
                $decoded['user_info']['username'] = (string) $request->input('username');
                $changed = true;
            }
            if ($request->has('password')) {
                $decoded['user_info']['password'] = (string) $request->input('password', '');
                $changed = true;
            }
        }

        if (isset($decoded['server_info']) && is_array($decoded['server_info'])) {
            $scheme = $request->getScheme();
            $host = $request->getHost();
            $port = (string) $request->getPort();

            $decoded['server_info']['url'] = $host;
            $decoded['server_info']['server_protocol'] = $scheme;

            if ($scheme === 'https') {
                $decoded['server_info']['https_port'] = $port;
                $decoded['server_info']['port'] = '80';
            } else {
                $decoded['server_info']['port'] = $port;
                $decoded['server_info']['https_port'] = '443';
            }

            $changed = true;
        }

        if (! $changed) {
            return $responseBody;
        }

        $encoded = json_encode($decoded);

        return $encoded !== false ? $encoded : $responseBody;
    }

    private function elapsedMs(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }
}
