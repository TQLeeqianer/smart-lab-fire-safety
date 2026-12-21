<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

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

    /** Classes running at this moment, in the lab's own time zone. */
    public function scopeInSession(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $local = ($at ?? now())->copy()->timezone(config('app.operational_timezone'));
        $time = $local->format('H:i:s');

        return $query->where('is_active', true)->where('weekday', $local->isoWeekday())
            ->where('starts_at', '<=', $time)->where('ends_at', '>', $time);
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
