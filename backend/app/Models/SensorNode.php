<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class SensorNode extends Model
{
    use SoftDeletes;

    protected $fillable = ['area_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'node_code', 'location', 'smoke_threshold', 'temperature_threshold', 'flame_threshold', 'use_global_thresholds', 'node_status', 'health_status', 'device_key_hash', 'last_seen_at', 'last_heartbeat_at', 'battery_percentage', 'wifi_rssi', 'firmware_version', 'calibrated_at', 'next_calibration_at', 'calibration_status'];

    protected $hidden = ['device_key_hash'];

    protected function casts(): array
    {
        return ['temperature_threshold' => 'decimal:2', 'flame_threshold' => 'boolean', 'use_global_thresholds' => 'boolean', 'map_x' => 'float', 'map_y' => 'float', 'last_seen_at' => 'datetime', 'last_heartbeat_at' => 'datetime', 'calibrated_at' => 'datetime', 'next_calibration_at' => 'datetime'];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'node_id');
    }

    public function readings(): HasMany
    {
        return $this->hasMany(SensorReading::class, 'node_id');
    }

    public function latestReading(): HasOne
    {
        // Only what the board itself sent: a drill's made-up readings must never make a quiet sensor look online.
        return $this->hasOne(SensorReading::class, 'node_id')->ofMany(['recorded_at' => 'max', 'id' => 'max'], fn ($query) => $query->where('source', '!=', 'simulation'));
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(AlertEvent::class, 'node_id');
    }

    public function maintenanceTickets(): HasMany
    {
        return $this->hasMany(MaintenanceTicket::class);
    }

    public function heartbeats(): HasMany
    {
        return $this->hasMany(SensorHeartbeat::class, 'node_id');
    }

    public function healthEvents(): HasMany
    {
        return $this->hasMany(SensorHealthEvent::class, 'node_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function floorPlanZone(): BelongsTo
    {
        return $this->belongsTo(FloorPlanZone::class);
    }

    /** Leaves out switched-off sensors in a removed building. A sensor that can still raise an alert always shows. */
    public function scopeInUse(Builder $query): Builder
    {
        return $query->where(fn (Builder $nodes) => $nodes->where('node_status', '!=', 'Inactive')
            ->orWhereDoesntHave('area.building', fn (Builder $building) => $building->where('status', 'Inactive')));
    }
}
