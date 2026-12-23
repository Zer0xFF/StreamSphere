<?php

namespace App\Http\Controllers;

use App\Models\Provider;
use App\Services\XtreamCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class XtreamBrowserController extends Controller
{
    public function __construct(
        private readonly XtreamCacheService $cacheService,
    ) {
    }

    public function index()
    {
        $providers = Provider::query()
            ->with(['deviceUsers' => fn ($query) => $query->orderBy('username')->select(['id', 'provider_id', 'username'])])
            ->orderBy('name')
            ->get(['id', 'name', 'portal_url', 'username', 'password']);

        return view('xtream-browser', compact('providers'));
    }

    public function categories(Request $request): JsonResponse
    {
        $this->increaseMemoryLimit();

        $provider = $this->resolveProvider($request);
        $type = $request->query('type', 'live');

        $action = match ($type) {
            'movie' => 'get_vod_categories',
            'series' => 'get_series_categories',
            default => 'get_live_categories',
        };

        $categories = $this->requestPlayerApiCached($provider, $action);

        return response()->json(['data' => $categories]);
    }

    public function search(Request $request): JsonResponse
    {
        $this->increaseMemoryLimit();

        $provider = $this->resolveProvider($request);
        $query = trim((string) $request->query('q', ''));
        $type = $request->query('type', 'live');
        $categoryId = $request->query('category_id');

        if ($query === '') {
            return response()->json(['data' => []]);
        }

        $items = $this->buildSearchIndex($provider, $type);
        $normalizedQuery = mb_strtolower($query);

        $filtered = collect($items)
            ->when($categoryId, fn ($collection) => $collection->where('category_id', (string) $categoryId))
            ->filter(fn (array $item) => str_contains($item['name_normalized'], $normalizedQuery))
            ->values();

        $categoryAction = match ($type) {
            'movie' => 'get_vod_categories',
            'series' => 'get_series_categories',
            default => 'get_live_categories',
        };

        $categoryMap = collect($this->requestPlayerApiCached($provider, $categoryAction))
            ->mapWithKeys(fn (array $category) => [
                (string) ($category['category_id'] ?? '') => (string) ($category['category_name'] ?? ''),
            ]);

        $filtered = $filtered->map(fn (array $item) => [
            'name' => $item['name'],
            'category_id' => $item['category_id'],
            'category_name' => $categoryMap->get((string) $item['category_id'], 'Unknown category'),
            'stream_id' => $item['stream_id'],
            'container_extension' => $item['container_extension'] ?? '',
        ]);

        return response()->json(['data' => $filtered]);
    }

    public function refreshCache(Request $request): JsonResponse
    {
        $this->increaseMemoryLimit();

        $provider = $this->resolveProvider($request);
        $type = $request->query('type', 'live');

        $actions = match ($type) {
            'movie' => ['get_vod_categories', 'get_vod_streams'],
            'series' => ['get_series_categories', 'get_series'],
            default => ['get_live_categories', 'get_live_streams'],
        };

        foreach ($actions as $action) {
            $this->cacheService->forgetPlayerApi($provider, $action);
        }

        $this->cacheService->store()->forget($this->searchIndexCacheKey($provider, $type));

        $this->requestPlayerApiCached($provider, $actions[0]);
        $this->buildSearchIndex($provider, $type);

        return response()->json(['status' => 'ok']);
    }

    private function resolveProvider(Request $request): Provider
    {
        return Provider::findOrFail((int) $request->query('provider_id'));
    }

    private function requestPlayerApiCached(Provider $provider, string $action, array $params = []): array
    {
        $result = $this->cacheService->fetchPlayerApi($provider, $action, $params);

        if (! $result['ok'] || $result['body'] === '') {
            return [];
        }

        $decoded = json_decode($result['body'], true);

        return is_array($decoded) ? $decoded : [];
    }

    private function buildSearchIndex(Provider $provider, string $type): array
    {
        return $this->cacheService->store()->remember(
            $this->searchIndexCacheKey($provider, $type),
            now()->addSeconds((int) config('xtream.cache_ttl', 3600)),
            function () use ($provider, $type) {
                $action = match ($type) {
                    'movie' => 'get_vod_streams',
                    'series' => 'get_series',
                    default => 'get_live_streams',
                };

                $items = $this->requestPlayerApiCached($provider, $action);

                return collect($items)->map(fn (array $item) => [
                    'name' => (string) ($item['name'] ?? ''),
                    'name_normalized' => mb_strtolower((string) ($item['name'] ?? '')),
                    'category_id' => (string) ($item['category_id'] ?? ''),
                    'stream_id' => $item['stream_id'] ?? ($item['series_id'] ?? null),
                    'container_extension' => (string) ($item['container_extension'] ?? ''),
                ])->all();
            }
        );
    }

    private function searchIndexCacheKey(Provider $provider, string $type): string
    {
        return "xtream_browser:{$provider->id}:search_index:{$type}";
    }

    private function increaseMemoryLimit(): void
    {
        ini_set('memory_limit', (string) env('XTREAM_BROWSER_MEMORY_LIMIT', '512M'));
    }
}
