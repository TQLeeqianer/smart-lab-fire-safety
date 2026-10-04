<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FloorPlan extends Model
{
    protected $fillable = ['area_id', 'name', 'location', 'image_path', 'scan_source', 'status', 'created_by'];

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
}
