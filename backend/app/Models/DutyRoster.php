<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class DutyRoster extends Model
{
    protected $fillable = ['user_id', 'substitute_user_id', 'shift_date', 'start_time', 'end_time', 'roster_status', 'attendance_status', 'absence_escalated_at'];

    protected function casts(): array
    {
        return ['shift_date' => 'date', 'absence_escalated_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function substitute(): BelongsTo
    {
        return $this->belongsTo(User::class, 'substitute_user_id');
    }

    public function attendanceEvents(): HasMany
    {
        return $this->hasMany(DutyAttendanceEvent::class);
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(RosterHandover::class);
    }

    public function displayStatus(?Carbon $now = null): string
    {
        if ($this->roster_status === 'Inactive') {
            return 'Cancelled';
        }

        $now ??= now(config('app.operational_timezone'));
        $timezone = config('app.operational_timezone');
        $start = Carbon::parse($this->shift_date->toDateString().' '.$this->start_time, $timezone);
        $end = Carbon::parse($this->shift_date->toDateString().' '.$this->end_time, $timezone);

        if ($now->lt($start)) {
            return 'Scheduled';
        }

        return $now->lt($end) ? 'Active' : 'Completed';
    }
}
