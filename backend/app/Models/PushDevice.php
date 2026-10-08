<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushDevice extends Model
{
    protected $fillable = ['user_id', 'platform', 'device_token', 'token_hash', 'is_active', 'last_seen_at'];

    protected $hidden = ['device_token', 'token_hash'];

    protected function casts(): array
    {
        return ['device_token' => 'encrypted', 'is_active' => 'boolean', 'last_seen_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
