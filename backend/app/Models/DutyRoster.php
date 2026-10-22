<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    // Seeded rows use 08:00:00 and plain dates while forms send 08:00, so store one format and compare times as times.
    public function setShiftDateAttribute(mixed $value): void
    {
        $this->attributes['shift_date'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function setStartTimeAttribute(?string $value): void
    {
        $this->attributes['start_time'] = self::normalizeTime($value);
    }

    public function setEndTimeAttribute(?string $value): void
    {
        $this->attributes['end_time'] = self::normalizeTime($value);
    }

    public static function normalizeTime(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->format('H:i:s');
    }

    public function scopeOverlapping(Builder $query, string $startTime, string $endTime): Builder
    {
        return $query->whereTime('start_time', '<', self::normalizeTime($endTime))
            ->whereTime('end_time', '>', self::normalizeTime($startTime));
    }

    public function scopeBetweenDates(Builder $query, mixed $start, mixed $end): Builder
    {
        return $query->whereDate('shift_date', '>=', Carbon::parse($start)->toDateString())
            ->whereDate('shift_date', '<=', Carbon::parse($end)->toDateString());
    }

    public static function hasEnded(mixed $shiftDate, string $endTime): bool
    {
        $timezone = config('app.operational_timezone');

        return Carbon::parse(Carbon::parse($shiftDate)->toDateString().' '.self::normalizeTime($endTime), $timezone)
            ->lte(now($timezone));
    }

    /** Scheduled shifts covering the given operational-time moment. */
    public function scopeOnDutyAt(Builder $query, ?Carbon $moment = null): Builder
    {
        $moment = ($moment ?? now())->copy()->timezone(config('app.operational_timezone'));

        return $query->where('roster_status', 'Scheduled')
            ->whereDate('shift_date', $moment->toDateString())
            ->whereTime('start_time', '<=', $moment->format('H:i:s'))
            ->whereTime('end_time', '>', $moment->format('H:i:s'));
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
