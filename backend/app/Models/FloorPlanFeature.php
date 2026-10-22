<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FloorPlanFeature extends Model
{
    public const TYPE_DOOR = 'door';

    public const TYPE_EMERGENCY_EXIT = 'emergency_exit';

    protected $fillable = [
        'floor_plan_id', 'area_id', 'feature_type', 'label', 'map_x', 'map_y', 'rotation_deg',
    ];

    protected function casts(): array
    {
        return [
            'map_x' => 'float',
            'map_y' => 'float',
            'rotation_deg' => 'float',
        ];
    }

    public function floorPlan(): BelongsTo
    {
        return $this->belongsTo(FloorPlan::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }
}
