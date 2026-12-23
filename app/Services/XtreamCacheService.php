<?php

namespace App\Services;

use App\Models\Provider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

class XtreamCacheService
{
    public function store(): CacheRepository
    {
        if (config('cache.default') === 'database') {
            return Cache::store('file');
        }

        return Cache::store(config('cache.default'));
    }

    public function playerApiKey(Provider $provider, string $action, array $extraParams = []): string
    {
        unset($extraParams['username'], $extraParams['password'], $extraParams['action']);
        ksort($extraParams);

        $actionSegment = $action !== '' ? $action : 'account_info';

        return sprintf(
            'xtream:provider:%d:player_api:%s:%s',
            $provider->id,
            $actionSegment,
            md5(json_encode($extraParams))
        );
    }

    public function fetchPlayerApi(
        Provider $provider,
        string $action = '',
        array $extraParams = [],
        bool $forceRefresh = false
    ): array {
        $cacheKey = $this->playerApiKey($provider, $action, $extraParams);
        $store = $this->store();

        if (! $forceRefresh) {
            $cached = $store->get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => $cached,
                    'cache_hit' => true,
                    'error' => null,
                ];
            }
        }

        $queryParams = $extraParams;
        $queryParams['username'] = $provider->username;
        $queryParams['password'] = $provider->password;
        if ($action !== '') {
            $queryParams['action'] = $action;
        }

        $portalUrl = rtrim($provider->portal_url, '/');

        try {
            $response = Http::timeout((int) config('xtream.api_timeout', 30))
                ->get("{$portalUrl}/player_api.php", $queryParams);
        } catch (ConnectionException $e) {
            return [
                'ok' => false,
                'status' => 502,
                'body' => '',
                'cache_hit' => false,
                'error' => $e->getMessage(),
            ];
        }

        $body = $response->body();

        if (! $response->successful()) {
            return [
                'ok' => false,
                'status' => $response->status(),
                'body' => $body,
                'cache_hit' => false,
                'error' => "Upstream returned HTTP {$response->status()}",
            ];
        }

        if ($this->shouldCacheJsonPayload($body)) {
            $store->put($cacheKey, $body, now()->addSeconds((int) config('xtream.cache_ttl', 3600)));
        }

        return [
            'ok' => true,
            'status' => $response->status(),
            'body' => $body,
            'cache_hit' => false,
            'error' => null,
        ];
    }

    public function forgetPlayerApi(Provider $provider, string $action, array $extraParams = []): void
    {
        $this->store()->forget($this->playerApiKey($provider, $action, $extraParams));
    }

    public function fetchEpgFile(Provider $provider, bool $forceRefresh = false): array
    {
        $epgDir = storage_path('app/epg');
        $path = "{$epgDir}/provider_{$provider->id}.xml";
        $ttl = (int) config('xtream.epg_cache_ttl', 3600);

        if (
            ! $forceRefresh
            && File::exists($path)
            && File::size($path) > 0
            && (time() - File::lastModified($path)) < $ttl
        ) {
            return [
                'ok' => true,
                'status' => 200,
                'path' => $path,
                'cache_hit' => true,
                'error' => null,
            ];
        }

        File::ensureDirectoryExists($epgDir);
        $tempPath = "{$path}.tmp." . uniqid('', true);
        $portalUrl = rtrim($provider->portal_url, '/');

        try {
            $response = Http::timeout((int) config('xtream.epg_timeout', 60))
                ->sink($tempPath)
                ->get("{$portalUrl}/xmltv.php", [
                    'username' => $provider->username,
                    'password' => $provider->password,
                ]);
        } catch (ConnectionException $e) {
            File::delete($tempPath);

            return [
                'ok' => false,
                'status' => 502,
                'path' => null,
                'cache_hit' => false,
                'error' => $e->getMessage(),
            ];
        }

        if (! $response->successful()) {
            File::delete($tempPath);

            return [
                'ok' => false,
                'status' => $response->status(),
                'path' => null,
                'cache_hit' => false,
                'error' => "Upstream returned HTTP {$response->status()}",
            ];
        }

        if (! File::exists($tempPath) || File::size($tempPath) === 0) {
            $body = $response->body();
            if ($body === '') {
                File::delete($tempPath);

                return [
                    'ok' => false,
                    'status' => 502,
                    'path' => null,
                    'cache_hit' => false,
                    'error' => 'Upstream returned empty EPG payload',
                ];
            }

            File::put($tempPath, $body);
        }

        File::move($tempPath, $path);

        return [
            'ok' => true,
            'status' => $response->status(),
            'path' => $path,
            'cache_hit' => false,
            'error' => null,
        ];
    }

    public function clearAll(): void
    {
        $this->store()->flush();

        if (config('cache.default') === 'database') {
            Cache::store('database')->flush();
        }

        $epgDir = storage_path('app/epg');
        if (File::isDirectory($epgDir)) {
            File::cleanDirectory($epgDir);
        }
    }

    private function shouldCacheJsonPayload(string $payload): bool
    {
        if ($payload === '') {
            return false;
        }

        $maxBytes = (int) env('XTREAM_BROWSER_CACHE_MAX_BYTES', 32 * 1024 * 1024);
        if (strlen($payload) > $maxBytes) {
            return false;
        }

        json_decode($payload, true);

        return json_last_error() === JSON_ERROR_NONE;
    }
}
