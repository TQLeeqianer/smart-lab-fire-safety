<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertReceipt extends Model
{
    protected $fillable = ['alert_id', 'user_id', 'channel', 'delivered_at', 'opened_at', 'acknowledged_at'];

    protected function casts(): array
    {
        return ['delivered_at' => 'datetime', 'opened_at' => 'datetime', 'acknowledged_at' => 'datetime'];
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
