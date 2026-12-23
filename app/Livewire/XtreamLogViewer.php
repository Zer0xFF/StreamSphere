<?php

namespace App\Livewire;

use App\Models\Provider;
use App\Models\XtreamLog;
use Livewire\Component;
use Livewire\WithPagination;

class XtreamLogViewer extends Component
{
    use WithPagination;

    public string $status = 'all';
    public string $actionType = '';
    public string $providerId = '';
    public string $category = '';
    public string $search = '';

    public const ACTION_LABELS = [
        'm3u8_proxy' => 'M3U8 Proxy',
        'media_redirect' => 'Media Redirect',
        'player_api' => 'Player API',
        'epg' => 'EPG (XMLTV)',
        'refresh_categories' => 'Refresh Categories',
        'clear_cache' => 'Clear Cache',
        'auth_failed' => 'Auth Failed',
    ];

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingActionType(): void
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
        $this->actionType = '';
        $this->providerId = '';
        $this->category = '';
        $this->search = '';
        $this->resetPage();
    }

    public function clearLogs(): void
    {
        XtreamLog::query()->delete();
        $this->resetPage();
    }

    public function render()
    {
        $query = XtreamLog::query()
            ->with('provider')
            ->latest('id');

        if ($this->status === 'failed' || $this->status === 'success') {
            $query->where('status', $this->status);
        }

        if ($this->actionType !== '') {
            $query->where('action_type', $this->actionType);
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
                $subQuery->where('device_username', 'like', $like)
                    ->orWhere('filename', 'like', $like)
                    ->orWhere('action_detail', 'like', $like)
                    ->orWhere('effective_host', 'like', $like)
                    ->orWhere('error_message', 'like', $like)
                    ->orWhere('client_ip', 'like', $like);
            });
        }

        return view('livewire.xtream-log-viewer', [
            'logs' => $query->paginate(25),
            'providers' => Provider::query()->orderBy('name')->get(['id', 'name']),
            'actionLabels' => self::ACTION_LABELS,
            'totalCount' => XtreamLog::count(),
            'successCount' => XtreamLog::where('status', 'success')->count(),
            'failedCount' => XtreamLog::where('status', 'failed')->count(),
            'proxyEnabled' => (bool) config('xtream.proxy_m3u8', false),
            'logMode' => (string) config('xtream.log_mode', 'all'),
        ]);
    }
}
