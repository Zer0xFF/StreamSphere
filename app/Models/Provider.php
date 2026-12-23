<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Provider extends Model
{
    use HasFactory;
    
    protected $fillable = ['name', 'portal_url', 'username', 'password'];

    public function deviceUsers(): HasMany
    {
        return $this->hasMany(DeviceUser::class);
    }
}
