<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FloorPlanZone extends Model
{
    public const TYPE_OPERATIONAL = 'Operational';

    public const TYPE_HAZARD = 'Hazard';

    public const TYPE_EXIT = 'Exit';

    public const ROLE_ROOM_BOUNDARY = 'RoomBoundary';

    public const ROLE_INTERNAL_ZONE = 'InternalZone';

    protected $fillable = ['floor_plan_id', 'area_id', 'sensor_node_id', 'name', 'zone_type', 'geometry_role', 'baseline_risk_level', 'polygon'];

    protected function casts(): array
    {
        return ['polygon' => 'array'];
    }

    public function floorPlan(): BelongsTo
    {
        return $this->belongsTo(FloorPlan::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function sensorNode(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class);
    }

    public function assets()
    {
        return $this->hasMany(Asset::class);
    }

    public function sensorNodes()
    {
        return $this->hasMany(SensorNode::class);
    }
}
