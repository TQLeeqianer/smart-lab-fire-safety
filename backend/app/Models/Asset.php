<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Asset extends Model
{
    protected $fillable = ['node_id', 'asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status'];

    protected function casts(): array
    {
        return ['estimated_value' => 'decimal:2'];
    }

    public function sensorNode(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }
}
