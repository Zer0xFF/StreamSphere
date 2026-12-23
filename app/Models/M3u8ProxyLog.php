<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M3u8ProxyLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'provider_id',
        'category',
        'device_username',
        'filename',
        'status',
        'http_status',
        'duration_ms',
        'effective_host',
        'rewritten',
        'client_ip',
        'user_agent',
        'error_message',
    ];

    protected $casts = [
        'http_status' => 'integer',
        'duration_ms' => 'integer',
        'rewritten' => 'boolean',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
