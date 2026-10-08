<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SensorHealthEvent extends Model
{
    protected $fillable = ['node_id', 'from_status', 'to_status', 'reason', 'observed_at', 'context'];

    protected function casts(): array
    {
        return ['observed_at' => 'datetime', 'context' => 'array'];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }
}
