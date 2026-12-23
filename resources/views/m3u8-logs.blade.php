<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('M3U8 Proxy Logs') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="p-4 sm:p-6 bg-white shadow sm:rounded-lg">
                @livewire('m3u8-proxy-log-viewer')
            </div>
        </div>
    </div>
</x-app-layout>
