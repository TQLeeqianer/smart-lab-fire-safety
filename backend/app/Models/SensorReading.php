<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SensorReading extends Model
{
    public $timestamps = false;

    protected $fillable = ['node_id', 'device_sequence_number', 'temperature', 'humidity', 'smoke_level', 'flame_detected', 'recorded_at', 'received_at', 'source'];

    protected function casts(): array
    {
        return ['temperature' => 'decimal:2', 'humidity' => 'decimal:2', 'flame_detected' => 'boolean', 'recorded_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function sensorNode(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(AlertEvent::class, 'sensor_reading_id');
    }

    public function scopeFromDevices(Builder $query): Builder
    {
        return $query->where('source', '!=', 'simulation');
    }
}
