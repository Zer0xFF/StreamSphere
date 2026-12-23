<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <button
                wire:click="setStatusFilter('all')"
                class="px-3 py-1.5 rounded-lg text-sm font-medium border {{ $status === 'all' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50' }}"
            >
                All ({{ $totalCount }})
            </button>
            <button
                wire:click="setStatusFilter('failed')"
                class="px-3 py-1.5 rounded-lg text-sm font-medium border {{ $status === 'failed' ? 'bg-red-600 text-white border-red-600' : 'bg-white text-red-700 border-red-200 hover:bg-red-50' }}"
            >
                Failures ({{ $failedCount }})
            </button>
            <button
                wire:click="setStatusFilter('success')"
                class="px-3 py-1.5 rounded-lg text-sm font-medium border {{ $status === 'success' ? 'bg-green-600 text-white border-green-600' : 'bg-white text-green-700 border-green-200 hover:bg-green-50' }}"
            >
                Success ({{ $successCount }})
            </button>
            <span class="ms-2 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $proxyEnabled ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' }}">
                XTREAM_PROXY_M3U8={{ $proxyEnabled ? 'true' : 'false' }}
            </span>
        </div>

        <div class="flex items-center gap-2">
            <button
                wire:click="$refresh"
                class="px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 text-sm"
            >
                Refresh
            </button>
            <button
                wire:click="resetFilters"
                class="px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 text-sm"
            >
                Reset filters
            </button>
            <button
                wire:click="clearLogs"
                wire:confirm="Clear all M3U8 proxy logs?"
                class="px-3 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-sm"
            >
                Clear logs
            </button>
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-4">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select wire:model.live="status" class="w-full border-gray-300 rounded-lg text-sm">
                <option value="all">All statuses</option>
                <option value="failed">Failures only</option>
                <option value="success">Success only</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Provider</label>
            <select wire:model.live="providerId" class="w-full border-gray-300 rounded-lg text-sm">
                <option value="">All providers</option>
                @foreach($providers as $provider)
                    <option value="{{ $provider->id }}">{{ $provider->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Category</label>
            <select wire:model.live="category" class="w-full border-gray-300 rounded-lg text-sm">
                <option value="">All categories</option>
                <option value="live">Live</option>
                <option value="movie">Movie</option>
                <option value="series">Series</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Search</label>
            <input
                wire:model.live.debounce.300ms="search"
                type="text"
                placeholder="Stream, device, host, error, IP"
                class="w-full border-gray-300 rounded-lg text-sm"
            />
        </div>
    </div>

    <div class="overflow-x-auto border rounded-lg">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Time</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Provider / Stream</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Device / IP</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Effective Host</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Latency</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Error</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 bg-white">
                @forelse($logs as $log)
                    <tr class="{{ $log->status === 'failed' ? 'bg-red-50/40' : '' }}">
                        <td class="px-4 py-2.5 whitespace-nowrap text-xs text-gray-600" title="{{ $log->created_at }}">
                            <div>{{ $log->created_at?->diffForHumans() }}</div>
                            <div class="text-[11px] text-gray-400">{{ $log->created_at?->format('Y-m-d H:i:s') }}</div>
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $log->status === 'failed' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">
                                {{ ucfirst($log->status) }}
                                @if($log->http_status)
                                    · {{ $log->http_status }}
                                @endif
                            </span>
                            @if($log->status === 'success' && ! $log->rewritten)
                                <div class="text-[11px] text-amber-700 mt-0.5">Not #EXTM3U</div>
                            @endif
                        </td>
                        <td class="px-4 py-2.5">
                            <div class="font-medium text-gray-900">{{ $log->filename }}</div>
                            <div class="text-xs text-gray-500">
                                {{ $log->provider?->name ?? 'Unknown provider' }} · {{ $log->category }}
                            </div>
                        </td>
                        <td class="px-4 py-2.5 text-xs text-gray-600">
                            <div>{{ $log->device_username ?? '—' }}</div>
                            <div class="text-gray-400">{{ $log->client_ip ?? '—' }}</div>
                        </td>
                        <td class="px-4 py-2.5 text-xs text-gray-700 font-mono">
                            {{ $log->effective_host ?? '—' }}
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap text-xs text-gray-600">
                            {{ $log->duration_ms !== null ? $log->duration_ms . ' ms' : '—' }}
                        </td>
                        <td class="px-4 py-2.5 text-xs text-red-700 max-w-xs break-words">
                            {{ $log->error_message ?? '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-sm text-gray-500">
                            No M3U8 proxy attempts match the current filters.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>
        {{ $logs->links() }}
    </div>
</div>
