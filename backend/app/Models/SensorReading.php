<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SensorReading extends Model
{
    public $timestamps = false;

    protected $fillable = ['node_id', 'temperature', 'humidity', 'smoke_level', 'flame_detected', 'recorded_at'];

    protected function casts(): array
    {
        return ['temperature' => 'decimal:2', 'humidity' => 'decimal:2', 'flame_detected' => 'boolean', 'recorded_at' => 'datetime'];
    }

    public function sensorNode(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }
}
