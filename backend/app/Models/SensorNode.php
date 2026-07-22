<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SensorNode extends Model
{
    protected $fillable = ['node_code', 'location', 'smoke_threshold', 'temperature_threshold', 'flame_threshold', 'node_status'];

    protected function casts(): array
    {
        return ['temperature_threshold' => 'decimal:2', 'flame_threshold' => 'boolean'];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function readings(): HasMany
    {
        return $this->hasMany(SensorReading::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(AlertEvent::class);
    }
}
