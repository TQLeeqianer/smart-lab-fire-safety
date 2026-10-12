<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FloorPlan extends Model
{
    protected $fillable = ['building_id', 'area_id', 'name', 'floor_label', 'location', 'image_path', 'scan_source', 'status', 'created_by'];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function zones(): HasMany
    {
        return $this->hasMany(FloorPlanZone::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function safetyDrills(): HasMany
    {
        return $this->hasMany(SafetyDrill::class);
    }

    public function coversArea(Area $area): bool
    {
        return self::query()->whereKey($this->id)->coveringArea($area)->exists();
    }

    public function scopeCoveringArea(Builder $query, Area $area): Builder
    {
        return $query->where(fn (Builder $plans) => $plans
            ->where('area_id', $area->id)
            ->orWhere(fn (Builder $buildingPlans) => $buildingPlans
                ->whereNull('area_id')
                ->where('building_id', $area->building_id)
                ->whereHas('zones', fn (Builder $zones) => $zones->where('area_id', $area->id))));
    }
}
