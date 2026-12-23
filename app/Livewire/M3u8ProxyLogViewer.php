<?php

namespace App\Livewire;

use App\Models\M3u8ProxyLog;
use App\Models\Provider;
use Livewire\Component;
use Livewire\WithPagination;

class M3u8ProxyLogViewer extends Component
{
    use WithPagination;

    public string $status = 'all';
    public string $providerId = '';
    public string $category = '';
    public string $search = '';

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingProviderId(): void
    {
        $this->resetPage();
    }

    public function updatingCategory(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function setStatusFilter(string $status): void
    {
        $this->status = $status;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->status = 'all';
        $this->providerId = '';
        $this->category = '';
        $this->search = '';
        $this->resetPage();
    }

    public function clearLogs(): void
    {
        M3u8ProxyLog::query()->delete();
        $this->resetPage();
    }

    public function render()
    {
        $query = M3u8ProxyLog::query()
            ->with('provider')
            ->latest('id');

        if ($this->status === 'failed' || $this->status === 'success') {
            $query->where('status', $this->status);
        }

        if ($this->providerId !== '') {
            $query->where('provider_id', (int) $this->providerId);
        }

        if ($this->category !== '') {
            $query->where('category', $this->category);
        }

        $search = trim($this->search);
        if ($search !== '') {
            $query->where(function ($subQuery) use ($search) {
                $like = "%{$search}%";
                $subQuery->where('filename', 'like', $like)
                    ->orWhere('device_username', 'like', $like)
                    ->orWhere('effective_host', 'like', $like)
                    ->orWhere('error_message', 'like', $like)
                    ->orWhere('client_ip', 'like', $like);
            });
        }

        return view('livewire.m3u8-proxy-log-viewer', [
            'logs' => $query->paginate(25),
            'providers' => Provider::query()->orderBy('name')->get(['id', 'name']),
            'totalCount' => M3u8ProxyLog::count(),
            'successCount' => M3u8ProxyLog::where('status', 'success')->count(),
            'failedCount' => M3u8ProxyLog::where('status', 'failed')->count(),
            'proxyEnabled' => (bool) config('xtream.proxy_m3u8', false),
        ]);
    }
}
