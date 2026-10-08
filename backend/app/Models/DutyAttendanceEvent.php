<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DutyAttendanceEvent extends Model
{
    protected $fillable = ['duty_roster_id', 'user_id', 'event_type', 'occurred_at', 'reason', 'context', 'recorded_by'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'context' => 'array'];
    }

    public function roster(): BelongsTo
    {
        return $this->belongsTo(DutyRoster::class, 'duty_roster_id');
    }
}
