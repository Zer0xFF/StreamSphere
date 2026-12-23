<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Xtream Browser') }}
        </h2>
    </x-slot>

    <div class="py-8" x-data="xtreamBrowser()" x-init="init()">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow sm:rounded-lg p-6 space-y-4">
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Provider</label>
                        <select x-model="providerId" @change="onProviderChange()" class="w-full border-gray-300 rounded-lg">
                            <option value="">Select provider</option>
                            @foreach($providers as $provider)
                                <option value="{{ $provider->id }}">{{ $provider->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Proxy Device</label>
                        <select x-model="selectedDeviceUsername" :disabled="!providerId || availableDevices().length === 0" class="w-full border-gray-300 rounded-lg disabled:bg-gray-100">
                            <template x-if="availableDevices().length === 0">
                                <option value="">Provider fallback (no devices)</option>
                            </template>
                            <template x-for="device in availableDevices()" :key="device">
                                <option :value="device" x-text="device"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Category</label>
                        <select x-model="selectedCategory" class="w-full border-gray-300 rounded-lg">
                            <option value="">All categories</option>
                            <template x-for="category in categories" :key="category.category_id">
                                <option :value="category.category_id" x-text="category.category_name"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
                        <div class="flex gap-2">
                            <input x-model="searchQuery" @keydown.enter.prevent="search()" type="text" placeholder="Search channels, shows, movies" class="w-full border-gray-300 rounded-lg" />
                            <button @click="search()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white">Go</button>
                            <button @click="refreshCache()" :disabled="loading || !providerId" class="px-4 py-2 rounded-lg bg-gray-100 text-gray-700 border border-gray-300 disabled:opacity-50">Refresh cache</button>
                        </div>
                    </div>
                </div>

                <div class="border-b border-gray-200">
                    <nav class="-mb-px flex space-x-6">
                        <button @click="changeTab('live')" :class="tabClass('live')" class="py-2 px-1 border-b-2 text-sm font-medium">Channels</button>
                        <button @click="changeTab('series')" :class="tabClass('series')" class="py-2 px-1 border-b-2 text-sm font-medium">TV Shows</button>
                        <button @click="changeTab('movie')" :class="tabClass('movie')" class="py-2 px-1 border-b-2 text-sm font-medium">Movies</button>
                    </nav>
                </div>

                <div class="space-y-2 max-h-[480px] overflow-auto">
                    <template x-if="loading">
                        <p class="text-sm text-gray-500">Loading...</p>
                    </template>
                    <template x-if="!loading && items.length === 0">
                        <p class="text-sm text-gray-500">No results found.</p>
                    </template>
                    <template x-for="item in items" :key="`${item.stream_id}-${item.name}`">
                        <div class="border rounded-md p-3 text-sm text-gray-800 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium truncate" x-text="item.name"></p>
                                <p class="text-xs text-gray-500" x-text="item.category_name ?? 'Unknown category'"></p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <template x-if="proxyStreamUrl(item)">
                                    <button
                                        @click="copyLink(proxyStreamUrl(item), `proxy-${item.stream_id}`)"
                                        class="px-2.5 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 text-xs"
                                        x-text="copiedKey === `proxy-${item.stream_id}` ? 'Copied!' : 'Copy Proxy'"
                                    ></button>
                                </template>
                                <template x-if="originalStreamUrl(item)">
                                    <button
                                        @click="copyLink(originalStreamUrl(item), `orig-${item.stream_id}`)"
                                        class="px-2.5 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 text-xs"
                                        x-text="copiedKey === `orig-${item.stream_id}` ? 'Copied!' : 'Copy Original'"
                                    ></button>
                                </template>
                                <button @click="openLightbox(item)" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs">Start stream</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <div x-show="lightboxOpen" x-transition class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4" @keydown.escape.window="closeLightbox()" @click.self="closeLightbox()" style="display:none;">
            <div class="bg-white w-full max-w-4xl rounded-lg shadow-xl overflow-hidden">
                <div class="flex items-center justify-between border-b px-4 py-3 gap-3">
                    <h3 class="font-semibold text-gray-900 truncate" x-text="currentItem?.name ?? 'Stream preview'"></h3>
                    <div class="flex items-center gap-2 shrink-0">
                        <template x-if="currentProxyUrl">
                            <button
                                @click="copyLink(currentProxyUrl, 'lightbox-proxy')"
                                class="px-2.5 py-1 rounded bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 text-xs"
                                x-text="copiedKey === 'lightbox-proxy' ? 'Copied!' : 'Copy Proxy Link'"
                            ></button>
                        </template>
                        <template x-if="currentOriginalUrl">
                            <button
                                @click="copyLink(currentOriginalUrl, 'lightbox-orig')"
                                class="px-2.5 py-1 rounded bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 text-xs"
                                x-text="copiedKey === 'lightbox-orig' ? 'Copied!' : 'Copy Original Link'"
                            ></button>
                        </template>
                        <button @click="closeLightbox()" class="text-gray-500 hover:text-gray-700 pl-2">✕</button>
                    </div>
                </div>
                <div class="p-4 space-y-3">
                    <template x-if="playerError">
                        <div class="rounded-md bg-red-50 border border-red-200 px-3 py-2 text-xs text-red-700" x-text="playerError"></div>
                    </template>
                    <div x-show="currentStreamUrl">
                        <video x-ref="videoPlayer" controls autoplay playsinline class="w-full rounded bg-black h-[60vh]"></video>
                    </div>
                    <template x-if="!currentStreamUrl">
                        <p class="text-sm text-gray-500">Streaming preview is only available for channels and movies.</p>
                    </template>
                </div>
            </div>
        </div>
    </div>

@php
    $providerConfigs = $providers->keyBy('id')->map(function ($provider) {
        return [
            'portal_url' => rtrim($provider->portal_url, '/'),
            'username' => $provider->username,
            'password' => $provider->password,
            'devices' => $provider->deviceUsers->pluck('username')->values()->all(),
        ];
    });
@endphp

    <script src="https://cdn.jsdelivr.net/npm/hls.js@1"></script>
    <script>
        function xtreamBrowser() {
            return {
                providerId: '',
                selectedDeviceUsername: '',
                activeTab: 'live',
                categories: [],
                selectedCategory: '',
                searchQuery: '',
                items: [],
                loading: false,
                refreshing: false,
                lightboxOpen: false,
                currentItem: null,
                currentStreamUrl: '',
                currentProxyUrl: '',
                currentOriginalUrl: '',
                playerError: '',
                hlsInstance: null,
                copiedKey: null,
                copiedTimer: null,
                providerConfigs: @json($providerConfigs),

                init() {},
                tabClass(tab) {
                    return this.activeTab === tab
                        ? 'border-indigo-500 text-indigo-600'
                        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300';
                },
                async changeTab(tab) {
                    this.activeTab = tab;
                    await this.reloadCategories();
                    if (this.searchQuery.trim() !== '') {
                        await this.search();
                    }
                },

                async refreshCache() {
                    if (!this.providerId) return;

                    this.refreshing = true;
                    await fetch(`/xtream-browser/refresh-cache?provider_id=${this.providerId}&type=${this.activeTab}`, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
                        },
                    });

                    await this.reloadCategories();
                    if (this.searchQuery.trim() !== '') {
                        await this.search();
                    }
                    this.refreshing = false;
                },
                async reloadCategories() {
                    this.categories = [];
                    this.selectedCategory = '';
                    this.items = [];
                    if (!this.providerId) return;

                    const res = await fetch(`/xtream-browser/categories?provider_id=${this.providerId}&type=${this.activeTab}`);
                    const json = await res.json();
                    this.categories = json.data ?? [];
                },
                availableDevices() {
                    const config = this.providerConfigs[this.providerId];
                    return config?.devices ?? [];
                },
                async onProviderChange() {
                    const devices = this.availableDevices();
                    this.selectedDeviceUsername = devices.length > 0 ? devices[0] : '';
                    await this.reloadCategories();
                },
                streamSuffix(item) {
                    if (!this.providerId || !item?.stream_id) {
                        return '';
                    }

                    const extension = (item?.container_extension || '').trim();

                    if (this.activeTab === 'live') {
                        const liveExtension = extension !== '' ? extension : 'm3u8';
                        return { category: 'live', filename: `${item.stream_id}.${liveExtension}` };
                    }

                    if (this.activeTab === 'movie') {
                        const movieExtension = extension !== '' ? extension : 'mp4';
                        return { category: 'movie', filename: `${item.stream_id}.${movieExtension}` };
                    }

                    return null;
                },
                originalStreamUrl(item) {
                    const meta = this.streamSuffix(item);
                    const config = this.providerConfigs[this.providerId];
                    if (!meta || !config) return '';

                    return `${config.portal_url}/${meta.category}/${config.username}/${config.password}/${meta.filename}`;
                },
                proxyStreamUrl(item) {
                    const meta = this.streamSuffix(item);
                    const config = this.providerConfigs[this.providerId];
                    if (!meta || !config) return '';

                    const proxyUser = this.selectedDeviceUsername || config.username;
                    const proxyPass = this.selectedDeviceUsername ? 'proxy' : config.password;

                    return `${window.location.origin}/${meta.category}/${proxyUser}/${proxyPass}/${meta.filename}`;
                },
                async copyLink(url, key) {
                    if (!url) return;

                    try {
                        if (navigator.clipboard && window.isSecureContext) {
                            await navigator.clipboard.writeText(url);
                        } else {
                            const textarea = document.createElement('textarea');
                            textarea.value = url;
                            textarea.style.position = 'fixed';
                            textarea.style.opacity = '0';
                            document.body.appendChild(textarea);
                            textarea.select();
                            document.execCommand('copy');
                            document.body.removeChild(textarea);
                        }

                        this.copiedKey = key;
                        clearTimeout(this.copiedTimer);
                        this.copiedTimer = setTimeout(() => {
                            if (this.copiedKey === key) {
                                this.copiedKey = null;
                            }
                        }, 1500);
                    } catch (err) {
                        console.error('Failed to copy link', err);
                    }
                },
                destroyPlayer() {
                    if (this.hlsInstance) {
                        this.hlsInstance.destroy();
                        this.hlsInstance = null;
                    }

                    const video = this.$refs.videoPlayer;
                    if (video) {
                        video.pause();
                        video.removeAttribute('src');
                        video.load();
                    }
                },
                attachPlayer(url) {
                    this.destroyPlayer();
                    this.playerError = '';

                    const video = this.$refs.videoPlayer;
                    if (!video || !url) return;

                    const isHls = /\.m3u8(\?|$)/i.test(url);

                    if (isHls) {
                        if (window.Hls && window.Hls.isSupported()) {
                            const hls = new window.Hls({
                                enableWorker: true,
                                lowLatencyMode: true,
                            });
                            this.hlsInstance = hls;

                            hls.on(window.Hls.Events.MANIFEST_PARSED, () => {
                                video.play().catch(() => {});
                            });

                            hls.on(window.Hls.Events.ERROR, (event, data) => {
                                if (!data.fatal) return;

                                if (data.type === window.Hls.ErrorTypes.MEDIA_ERROR) {
                                    hls.recoverMediaError();
                                    return;
                                }

                                this.playerError = `Playback error (${data.type}: ${data.details})`;
                                hls.destroy();
                                this.hlsInstance = null;
                            });

                            hls.loadSource(url);
                            hls.attachMedia(video);
                        } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                            video.src = url;
                            video.play().catch(() => {});
                        } else {
                            this.playerError = 'HLS playback is not supported in this browser.';
                        }
                    } else {
                        video.src = url;
                        video.play().catch(() => {});
                    }
                },
                openLightbox(item) {
                    this.currentItem = item;
                    this.currentProxyUrl = this.proxyStreamUrl(item);
                    this.currentOriginalUrl = this.originalStreamUrl(item);
                    this.currentStreamUrl = this.currentProxyUrl;
                    this.playerError = '';
                    this.lightboxOpen = true;

                    this.$nextTick(() => {
                        this.attachPlayer(this.currentStreamUrl);
                    });
                },
                closeLightbox() {
                    this.destroyPlayer();
                    this.lightboxOpen = false;
                    this.currentItem = null;
                    this.currentStreamUrl = '';
                    this.currentProxyUrl = '';
                    this.currentOriginalUrl = '';
                    this.playerError = '';
                },
                async search() {
                    if (!this.providerId || this.searchQuery.trim() === '') {
                        this.items = [];
                        return;
                    }

                    this.loading = true;
                    const params = new URLSearchParams({
                        provider_id: this.providerId,
                        type: this.activeTab,
                        q: this.searchQuery,
                    });

                    if (this.selectedCategory) {
                        params.append('category_id', this.selectedCategory);
                    }

                    const res = await fetch(`/xtream-browser/search?${params.toString()}`);
                    const json = await res.json();
                    this.items = json.data ?? [];
                    this.loading = false;
                },
            }
        }
    </script>
</x-app-layout>
