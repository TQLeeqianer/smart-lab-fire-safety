<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertAssetSnapshot extends Model
{
    protected $fillable = ['asset_id', 'asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status'];

    protected function casts(): array
    {
        return ['estimated_value' => 'decimal:2'];
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(AlertEvent::class, 'alert_id');
    }
}
