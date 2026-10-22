<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Area extends Model
{
    protected $fillable = ['building_id', 'code', 'name', 'area_type', 'building', 'floor', 'ceiling_height_m', 'room_code', 'person_in_charge_id', 'status'];

    protected function casts(): array
    {
        return ['ceiling_height_m' => 'float'];
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /** The building's current name; the old free-text `building` column is only a fallback for rooms not linked yet. */
    public function buildingName(): ?string
    {
        return $this->building()->value('name') ?? ($this->attributes['building'] ?? null);
    }

    public function personInCharge(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_in_charge_id');
    }

    public function floorPlans(): HasMany
    {
        return $this->hasMany(FloorPlan::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function sensorNodes(): HasMany
    {
        return $this->hasMany(SensorNode::class);
    }

    public function safetyDrills(): HasMany
    {
        return $this->hasMany(SafetyDrill::class);
    }

    public function floorPlanFeatures(): HasMany
    {
        return $this->hasMany(FloorPlanFeature::class);
    }
}
