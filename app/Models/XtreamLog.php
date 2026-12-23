<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class XtreamLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'action_type',
        'provider_id',
        'category',
        'device_username',
        'filename',
        'action_detail',
        'status',
        'http_status',
        'duration_ms',
        'effective_host',
        'rewritten',
        'cache_hit',
        'client_ip',
        'user_agent',
        'error_message',
    ];

    protected $casts = [
        'http_status' => 'integer',
        'duration_ms' => 'integer',
        'rewritten' => 'boolean',
        'cache_hit' => 'boolean',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
