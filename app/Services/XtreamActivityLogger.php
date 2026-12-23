<?php

namespace App\Services;

use App\Models\XtreamLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class XtreamActivityLogger
{
    public function record(string $actionType, string $status, array $attributes = [], ?Request $request = null): void
    {
        $mode = strtolower((string) config('xtream.log_mode', 'all'));

        if ($mode === 'off') {
            return;
        }

        if ($mode === 'failed' && $status !== 'failed') {
            return;
        }

        $payload = array_merge([
            'action_type' => $actionType,
            'status' => $status,
            'rewritten' => false,
            'cache_hit' => false,
        ], $attributes);

        if ($request !== null) {
            $payload['client_ip'] ??= $request->ip();
            $payload['user_agent'] ??= $this->truncateUserAgent($request->userAgent());
        }

        if (isset($payload['error_message']) && is_string($payload['error_message'])) {
            $payload['error_message'] = Str::limit($payload['error_message'], 500);
        }

        try {
            XtreamLog::create($payload);
            $this->maybePrune();
        } catch (Throwable $e) {
            Log::warning('Failed to persist Xtream activity log', [
                'action_type' => $actionType,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function prune(?int $retentionDays = null): int
    {
        $days = $retentionDays ?? (int) config('xtream.log_retention_days', 7);

        if ($days <= 0) {
            return 0;
        }

        return XtreamLog::where('created_at', '<', now()->subDays($days))->delete();
    }

    public function extractHost(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        return isset($parts['port'])
            ? "{$parts['host']}:{$parts['port']}"
            : $parts['host'];
    }

    private function maybePrune(): void
    {
        $days = (int) config('xtream.log_retention_days', 7);

        if ($days <= 0) {
            return;
        }

        if (random_int(1, 100) === 1) {
            $this->prune($days);
        }
    }

    private function truncateUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }

        return Str::limit($userAgent, 255, '');
    }
}
