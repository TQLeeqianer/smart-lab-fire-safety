<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class DutyRoster extends Model
{
    protected $fillable = ['user_id', 'substitute_user_id', 'building_id', 'shift_date', 'start_time', 'end_time', 'roster_status', 'attendance_status', 'absence_escalated_at'];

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

    /** A shift whose end time is not after its start time runs past midnight and ends the next morning. */
    public static function crossesMidnight(?string $startTime, ?string $endTime): bool
    {
        return $startTime !== null && $endTime !== null && self::normalizeTime($endTime) <= self::normalizeTime($startTime);
    }

    /**
     * When a shift starts and ends, in operational time.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function window(mixed $shiftDate, string $startTime, string $endTime): array
    {
        $timezone = config('app.operational_timezone');
        $date = Carbon::parse($shiftDate)->toDateString();
        $start = Carbon::parse($date.' '.self::normalizeTime($startTime), $timezone);
        $end = Carbon::parse($date.' '.self::normalizeTime($endTime), $timezone);

        return [$start, self::crossesMidnight($startTime, $endTime) ? $end->addDay() : $end];
    }

    public function startsAt(): Carbon
    {
        return self::window($this->shift_date, $this->start_time, $this->end_time)[0];
    }

    public function endsAt(): Carbon
    {
        return self::window($this->shift_date, $this->start_time, $this->end_time)[1];
    }

    /** "22:00 - 06:00 next day", as the roster pages show a shift. */
    public function timeLabel(): string
    {
        return substr((string) $this->start_time, 0, 5).' - '.substr((string) $this->end_time, 0, 5).($this->isOvernight() ? ' next day' : '');
    }

    public function isOvernight(): bool
    {
        return self::crossesMidnight($this->start_time, $this->end_time);
    }

    /** Whether this person already has a scheduled shift that overlaps the given one, overnight shifts included. */
    public static function clashes(int $userId, mixed $shiftDate, string $startTime, string $endTime, ?int $ignoreId = null): bool
    {
        [$start, $end] = self::window($shiftDate, $startTime, $endTime);
        $date = Carbon::parse($shiftDate);

        return self::query()->where('user_id', $userId)->where('roster_status', 'Scheduled')
            ->betweenDates($date->copy()->subDay(), $date->copy()->addDay())
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->get()
            ->contains(fn (self $shift) => $shift->startsAt()->lt($end) && $shift->endsAt()->gt($start));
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

    /** Whether the shift is already over. Without a start time the shift is taken to end on its own date. */
    public static function hasEnded(mixed $shiftDate, string $endTime, ?string $startTime = null): bool
    {
        return self::window($shiftDate, $startTime ?? '00:00', $endTime)[1]->lte(now(config('app.operational_timezone')));
    }

    /** Scheduled shifts covering the given operational-time moment, including overnight shifts that began yesterday. */
    public function scopeOnDutyAt(Builder $query, ?Carbon $moment = null): Builder
    {
        $moment = ($moment ?? now())->copy()->timezone(config('app.operational_timezone'));
        $time = $moment->format('H:i:s');

        return $query->where('roster_status', 'Scheduled')->where(fn (Builder $query) => $query
            ->where(fn (Builder $today) => $today->whereDate('shift_date', $moment->toDateString())
                ->whereTime('start_time', '<=', $time)
                ->where(fn (Builder $end) => $end->whereTime('end_time', '>', $time)->orWhereColumn('end_time', '<=', 'start_time')))
            ->orWhere(fn (Builder $yesterday) => $yesterday->whereDate('shift_date', $moment->copy()->subDay()->toDateString())
                ->whereColumn('end_time', '<=', 'start_time')
                ->whereTime('end_time', '>', $time)));
    }

    /**
     * Shifts that cover the given building(s): those for that building and those for every building. With no
     * building known, every shift counts.
     *
     * @param  int|list<int>|null  $buildingIds
     */
    public function scopeCovering(Builder $query, int|array|null $buildingIds): Builder
    {
        $ids = array_values(array_filter((array) $buildingIds));

        return $ids === [] ? $query : $query->where(fn (Builder $query) => $query->whereNull('building_id')->orWhereIn('building_id', $ids));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The building this shift looks after; none means every building. */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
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
        [$start, $end] = [$this->startsAt(), $this->endsAt()];

        if ($now->lt($start)) {
            return 'Scheduled';
        }

        return $now->lt($end) ? 'Active' : 'Completed';
    }
}
