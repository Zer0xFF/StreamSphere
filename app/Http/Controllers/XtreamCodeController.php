<?php

namespace App\Http\Controllers;

use App\Models\M3u8ProxyLog;
use App\Services\M3u8Rewriter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Device;
use App\Models\Provider;
use App\Models\CategoryAction;
use App\Models\CategoryFilter;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class XtreamCodeController extends Controller
{
    private function reformatJson($filteredCategories)
    {
        $id = 0;
        $reformattedJson = [];

        foreach($filteredCategories as $category)
            $reformattedJson[$id++] = $category;

        return $reformattedJson;
    }

    public function PlayerApi(Request $request)
    {
        Log::info('Request to /player_api.php:', $request->all());
        set_time_limit(60);
        ini_set('memory_limit', '512M');

        $action = $request->query('action', '');
        $username = $request->query('username', 'default');

        $provider = $request->get('provider');

        $queryParams = $request->except(['username', 'password', 'action']);
        $queryParamsString = http_build_query($queryParams);
        $cacheKey = "{$provider->name}_{$action}_{$provider->username}_{$queryParamsString}";

        $queryParams['username'] = $provider->username;
        $queryParams['password'] = $provider->password;
        $queryParams['action'] = $action;

        $responseBody = Cache::remember($cacheKey, 1 * 60 * 60, function () use ($provider, $queryParams) {
            $response = Http::get("{$provider->portal_url}/player_api.php", $queryParams);
            return $response->body();
        });

        $shouldFilterCategories = !empty($action) && !preg_match('/_info$/', $action);

        if (!$shouldFilterCategories) {
            return response($responseBody, 200)->header('Content-Type', 'application/json');
        }

        if (is_array($responseBody)) {
            $jsonReturn = $responseBody;
        } else {
            if (!is_string($responseBody)) {
                return response()->json([]);
            }

            $jsonReturn = json_decode($responseBody, true);

            if (!is_array($jsonReturn)) {
                return response($responseBody, 200)->header('Content-Type', 'application/json');
            }
        }

        if($shouldFilterCategories)
        {
            $categoriesAction = CategoryAction::where('action', str_replace(['get_', '_streams', '_categories'], '', $action))
                ->where('provider_id', $provider->id)
                ->pluck('category_id')
                ->toArray();

            if($categoriesAction)
            {
                $jsonReturn = array_filter($jsonReturn, function ($item) use ($categoriesAction) {
                    return !in_array($item['category_id'], $categoriesAction);
                });
                $jsonReturn = $this->reformatJson($jsonReturn);
            }
        }

        return response()->json($jsonReturn);
    }

    public function clearCache(Request $request)
    {
        Cache::flush();
        return ["CACHE" => "CLEARED"];
    }

    public function getEPG(Request $request)
    {
        $provider = $request->get('provider');
        $cacheKey = "{$provider->name}_xmltv";

        ini_set('memory_limit', '512M');

        $body = Cache::remember($cacheKey, 1 * 60 * 60, function () use ($provider) {
            $response = Http::get("{$provider->portal_url}/xmltv.php", [
                'username' => $provider->username,
                'password' => $provider->password,
            ]);

            return $response->body();
        });

        return $body;
    }

    public function redirectToExternal(Request $request, $category, $username, $password, $filename)
    {
        $provider = $request->get('provider');
        $portalUrl = rtrim($provider->portal_url, '/');
        $targetUrl = "{$portalUrl}/{$category}/{$provider->username}/{$provider->password}/{$filename}";

        if ($queryString = $request->getQueryString()) {
            $targetUrl .= "?{$queryString}";
        }

        if ($this->shouldProxyM3u8($filename)) {
            return $this->proxyM3u8($request, $provider, $category, $username, $filename, $targetUrl);
        }

        return redirect()->away($targetUrl);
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
        $http = Http::timeout(15);

        if ($userAgent = $request->userAgent()) {
            $http = $http->withUserAgent($userAgent);
        }

        try {
            $response = $http->get($targetUrl);
        } catch (ConnectionException $e) {
            Log::warning('Failed to fetch upstream M3U8 playlist', [
                'error' => $e->getMessage(),
            ]);

            $this->recordM3u8ProxyLog([
                'provider_id' => $provider->id,
                'category' => $category,
                'device_username' => $deviceUsername,
                'filename' => $filename,
                'status' => 'failed',
                'http_status' => 502,
                'duration_ms' => $this->elapsedMs($startedAt),
                'effective_host' => $this->extractHost($targetUrl),
                'rewritten' => false,
                'client_ip' => $request->ip(),
                'user_agent' => $this->truncateUserAgent($request->userAgent()),
                'error_message' => Str::limit($e->getMessage(), 500),
            ]);

            return response('Upstream M3U8 unavailable', 502);
        }

        $effectiveUri = (string) ($response->effectiveUri() ?? '');
        $baseUrl = $effectiveUri !== '' ? $effectiveUri : $targetUrl;
        $effectiveHost = $this->extractHost($baseUrl);

        if (! $response->successful()) {
            Log::warning('Upstream M3U8 playlist returned non-success status', [
                'status' => $response->status(),
            ]);

            $this->recordM3u8ProxyLog([
                'provider_id' => $provider->id,
                'category' => $category,
                'device_username' => $deviceUsername,
                'filename' => $filename,
                'status' => 'failed',
                'http_status' => $response->status(),
                'duration_ms' => $this->elapsedMs($startedAt),
                'effective_host' => $effectiveHost,
                'rewritten' => false,
                'client_ip' => $request->ip(),
                'user_agent' => $this->truncateUserAgent($request->userAgent()),
                'error_message' => "Upstream returned HTTP {$response->status()}",
            ]);

            return response($response->body(), $response->status());
        }

        $body = $response->body();
        $isM3u8 = str_starts_with(ltrim($body, "\xEF\xBB\xBF \t\r\n"), '#EXTM3U');

        $rewriter = app(M3u8Rewriter::class);
        $rewrittenBody = $rewriter->rewrite($body, $baseUrl);

        $this->recordM3u8ProxyLog([
            'provider_id' => $provider->id,
            'category' => $category,
            'device_username' => $deviceUsername,
            'filename' => $filename,
            'status' => 'success',
            'http_status' => $response->status(),
            'duration_ms' => $this->elapsedMs($startedAt),
            'effective_host' => $effectiveHost,
            'rewritten' => $isM3u8,
            'client_ip' => $request->ip(),
            'user_agent' => $this->truncateUserAgent($request->userAgent()),
            'error_message' => null,
        ]);

        $contentType = $response->header('Content-Type') ?: 'application/vnd.apple.mpegurl';

        return response($rewrittenBody, $response->status())
            ->header('Content-Type', $contentType)
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    private function recordM3u8ProxyLog(array $attributes): void
    {
        try {
            M3u8ProxyLog::create($attributes);
        } catch (\Throwable $e) {
            Log::warning('Failed to persist M3U8 proxy log', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function elapsedMs(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }

    private function extractHost(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        return isset($parts['port'])
            ? "{$parts['host']}:{$parts['port']}"
            : $parts['host'];
    }

    private function truncateUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }

        return Str::limit($userAgent, 255, '');
    }

    public function refreshCategories(Request $request)
    {
        Log::info('Request to /refreshcats', $request->all());
        set_time_limit(300);

        $username = $request->query('username', 'default');
        $provider = $request->get('provider');

        $queryParams = $request->except(['username', 'password', 'action']);
        $queryParamsString = http_build_query($queryParams);

        $queryParams['username'] = $provider->username;
        $queryParams['password'] = $provider->password;

        foreach(['get_vod_categories', 'get_series_categories', 'get_live_categories'] as $action)
        {
            $cacheKey = "{$provider->name}_{$action}_{$provider->username}_{$queryParamsString}";
            $queryParams['action'] = $action;

            $jsonReturn = Cache::remember($cacheKey, 1 * 60 * 60, function () use ($provider, $queryParams) {
                $response = Http::get("{$provider->portal_url}/player_api.php", $queryParams);
                return $response->json();
            });

            if (!is_array($jsonReturn)) {
                continue;
            }

            $action = str_replace(['get_', '_categories'], '', $action);
            foreach($jsonReturn as $category)
            {
                $categoryAction = CategoryAction::withoutGlobalScope('hidden')->updateOrCreate(
                    [
                        'provider_id' => $provider->id,
                        'category_id' => $category['category_id'],
                        'action' => $action,
                    ],
                    [
                        'category_name' => $category['category_name'],
                    ]
                );
                $categoryAction->save();
            }
        }

        return response()->json(["DONE" => "0"]);
    }
}
