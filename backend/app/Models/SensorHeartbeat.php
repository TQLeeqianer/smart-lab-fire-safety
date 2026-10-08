<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SensorHeartbeat extends Model
{
    protected $fillable = ['node_id', 'device_sequence', 'incident_mode', 'battery_percentage', 'wifi_rssi', 'firmware_version', 'reported_at'];

    protected function casts(): array
    {
        return ['incident_mode' => 'boolean', 'reported_at' => 'datetime'];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }
}
