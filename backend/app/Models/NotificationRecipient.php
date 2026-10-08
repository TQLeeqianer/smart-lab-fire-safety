<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationRecipient extends Model
{
    protected $fillable = ['user_id', 'display_name', 'telegram_chat_id', 'minimum_severity', 'receive_escalations_only', 'is_active'];

    protected function casts(): array
    {
        return ['receive_escalations_only' => 'boolean', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
