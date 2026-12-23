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
                M3U8 Proxy: {{ $proxyEnabled ? 'ON' : 'OFF' }}
            </span>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700">
                Log Mode: {{ $logMode }}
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
                wire:confirm="Clear all activity logs?"
                class="px-3 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-sm"
            >
                Clear logs
            </button>
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-5">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select wire:model.live="status" class="w-full border-gray-300 rounded-lg text-sm">
                <option value="all">All statuses</option>
                <option value="failed">Failures only</option>
                <option value="success">Success only</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Action</label>
            <select wire:model.live="actionType" class="w-full border-gray-300 rounded-lg text-sm">
                <option value="">All actions</option>
                @foreach($actionLabels as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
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
                <option value="timeshift">Timeshift</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Search</label>
            <input
                wire:model.live.debounce.300ms="search"
                type="text"
                placeholder="Username, stream, action, host, error, IP"
                class="w-full border-gray-300 rounded-lg text-sm"
            />
        </div>
    </div>

    <div class="overflow-x-auto border rounded-lg">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Time</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Action / Status</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Provider / Target</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Username / IP</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Host / Info</th>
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
                        <td class="px-4 py-2.5 whitespace-nowrap space-y-1">
                            <div>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-800">
                                    {{ $actionLabels[$log->action_type] ?? $log->action_type }}
                                </span>
                            </div>
                            <div>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $log->status === 'failed' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">
                                    {{ ucfirst($log->status) }}
                                    @if($log->http_status)
                                        · {{ $log->http_status }}
                                    @endif
                                </span>
                            </div>
                        </td>
                        <td class="px-4 py-2.5">
                            <div class="font-medium text-gray-900">
                                {{ $log->filename ?? $log->action_detail ?? '—' }}
                            </div>
                            <div class="text-xs text-gray-500">
                                {{ $log->provider?->name ?? '—' }}
                                @if($log->category)
                                    · {{ $log->category }}
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-2.5 text-xs text-gray-700">
                            <div class="flex items-center gap-1.5">
                                <span class="font-medium">{{ $log->device_username ?? '—' }}</span>
                                @if($log->device_username && $log->provider && $log->device_username === $log->provider->username)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-amber-100 text-amber-800">provider</span>
                                @elseif($log->device_username && $log->provider)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-indigo-100 text-indigo-800">device</span>
                                @endif
                            </div>
                            <div class="text-gray-400">{{ $log->client_ip ?? '—' }}</div>
                        </td>
                        <td class="px-4 py-2.5 text-xs text-gray-700">
                            <div class="font-mono">{{ $log->effective_host ?? '—' }}</div>
                            <div class="flex flex-wrap gap-1 mt-0.5">
                                @if($log->action_detail === 'fallback_redirect')
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-purple-100 text-purple-800">fell back to redirect</span>
                                @endif
                                @if($log->cache_hit)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-blue-100 text-blue-800">cache hit</span>
                                @endif
                                @if($log->action_type === 'm3u8_proxy' && $log->status === 'success')
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium {{ $log->rewritten ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $log->rewritten ? 'rewritten' : 'not #EXTM3U' }}
                                    </span>
                                @endif
                            </div>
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
                            No activity logs match the current filters.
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
