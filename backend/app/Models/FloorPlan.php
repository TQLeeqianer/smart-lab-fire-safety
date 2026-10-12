<?php

namespace App\Models;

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
        if ($this->area_id !== null) {
            return (int) $this->area_id === (int) $area->id;
        }

        return $this->building_id !== null
            && (int) $this->building_id === (int) $area->building_id
            && $this->zones()->where('area_id', $area->id)->exists();
    }
}
