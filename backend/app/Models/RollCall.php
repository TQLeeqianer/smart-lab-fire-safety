<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One headcount at an assembly point, started by a fire alert or by hand. */
class RollCall extends Model
{
    protected $fillable = ['muster_point_id', 'alert_event_id', 'started_by', 'ended_by', 'practice', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return ['practice' => 'boolean', 'started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function musterPoint(): BelongsTo
    {
        return $this->belongsTo(MusterPoint::class);
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(AlertEvent::class, 'alert_event_id');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function checkIns(): HasMany
    {
        return $this->hasMany(RollCallCheckIn::class);
    }
}
