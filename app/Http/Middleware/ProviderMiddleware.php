<?php

namespace App\Http\Middleware;

use App\Models\DeviceUser;
use App\Models\Provider;
use App\Services\XtreamActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProviderMiddleware
{
    public function __construct(
        private readonly XtreamActivityLogger $activityLogger,
    ) {
    }

    private function GetProvider($username)
    {
        if (! $username) {
            return null;
        }

        $device = DeviceUser::where('username', $username)->first();
        if ($device) {
            return $device->provider;
        }

        // some IPTV players get the username and password from player_api.php
        return Provider::where('username', $username)->first();
    }

    public function handle(Request $request, Closure $next): Response
    {
        $username = $request->input('username');
        if (! $username) {
            $username = $request->route('username');
        }

        $provider = $this->GetProvider($username);
        if ($provider) {
            $request->merge(['provider' => $provider]);

            return $next($request);
        }

        $this->activityLogger->record('auth_failed', 'failed', [
            'category' => $request->route('category'),
            'device_username' => is_string($username) ? $username : null,
            'filename' => $request->route('filename'),
            'action_detail' => $request->path(),
            'http_status' => 404,
            'error_message' => 'Device not found',
        ], $request);

        return response()->json(['error' => 'Device not found'], 404);
    }
}
