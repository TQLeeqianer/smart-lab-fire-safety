<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use SoftDeletes;

    protected $fillable = ['node_id', 'area_id', 'asset_type_id', 'floor_plan_zone_id', 'asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status', 'map_x', 'map_y'];

    protected function casts(): array
    {
        return ['estimated_value' => 'decimal:2', 'map_x' => 'float', 'map_y' => 'float'];
    }

    public function sensorNode(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function assetType(): BelongsTo
    {
        return $this->belongsTo(AssetType::class);
    }

    public function floorPlanZone(): BelongsTo
    {
        return $this->belongsTo(FloorPlanZone::class);
    }
}
