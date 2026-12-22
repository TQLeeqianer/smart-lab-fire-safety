<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A weekly class held in one lab, with its lecturer and students. The lecturer ticks this list off during a fire. */
class LabClass extends Model
{
    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    protected $fillable = ['name', 'area_id', 'lecturer_id', 'weekday', 'starts_at', 'ends_at', 'is_active'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'is_active' => 'boolean'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'lab_class_student');
    }

    public function days(): HasMany
    {
        return $this->hasMany(ClassDay::class);
    }

    /**
     * Classes running at this moment, in the lab's own time zone: on their weekday unless moved away from today, or
     * moved onto today at their new times.
     */
    public function scopeInSession(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $local = ($at ?? now())->copy()->timezone(config('app.operational_timezone'));
        $time = $local->format('H:i:s');
        $date = $local->toDateString();

        return $query->where('is_active', true)->where(fn (Builder $running) => $running
            ->where(fn (Builder $weekly) => $weekly->where('weekday', $local->isoWeekday())
                ->where('starts_at', '<=', $time)->where('ends_at', '>', $time)
                ->whereDoesntHave('days', fn (Builder $day) => $day->whereDate('date', $date)->where('session', 'moved')))
            ->orWhereHas('days', fn (Builder $day) => $day->whereDate('date', $date)->where('session', 'extra')
                ->where('starts_at', '<=', $time)->where('ends_at', '>', $time)));
    }

    /**
     * When this class runs on a date: its weekly times, the new times when moved onto that date, or null when it does
     * not run then (another weekday, or moved away). Pass the date's ClassDay when already loaded.
     *
     * @return array{starts_at: string, ends_at: string}|null
     */
    public function sessionOn(CarbonInterface $date, ?ClassDay $day = null, bool $dayLoaded = false): ?array
    {
        if (! $dayLoaded) {
            $day = $this->days()->whereDate('date', $date->toDateString())->first();
        }
        if ($day?->session === 'moved') {
            return null;
        }
        if ($day?->session === 'extra') {
            return ['starts_at' => (string) $day->starts_at, 'ends_at' => (string) $day->ends_at];
        }

        return $this->weekday === $date->isoWeekday() ? ['starts_at' => (string) $this->starts_at, 'ends_at' => (string) $this->ends_at] : null;
    }

    /** @param  list<int>|int  $buildingIds */
    public function scopeInBuilding(Builder $query, array|int $buildingIds): Builder
    {
        return $query->whereHas('room', fn (Builder $room) => $room->whereIn('building_id', (array) $buildingIds));
    }

    public function timeLabel(): string
    {
        return self::WEEKDAYS[$this->weekday].' '.substr((string) $this->starts_at, 0, 5).'–'.substr((string) $this->ends_at, 0, 5);
    }
}
