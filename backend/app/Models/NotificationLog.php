<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationLog extends Model
{
    protected $fillable = ['alert_id', 'user_id', 'telegram_chat_id', 'message_status', 'attempt_count', 'last_error', 'sent_at'];

    protected $hidden = ['telegram_chat_id'];

    public function setMessageStatusAttribute(string $value): void
    {
        $this->attributes['message_status'] = strtolower($value);
    }

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(AlertEvent::class, 'alert_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
