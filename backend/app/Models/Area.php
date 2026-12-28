<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Area extends Model
{
    protected $fillable = ['building_id', 'code', 'name', 'area_type', 'building', 'floor', 'ceiling_height_m', 'room_code', 'person_in_charge_id', 'status'];

    protected function casts(): array
    {
        return ['ceiling_height_m' => 'float'];
    }

    /** The system code made from the building and room codes (e.g. BLD-SCI-R01), numbered if already taken. */
    public static function systemCodeFor(Building $building, string $roomCode, int $ignoreAreaId = 0): string
    {
        $base = trim(Str::limit((string) preg_replace('/[^A-Z0-9]+/', '-', strtoupper($building->code.'-'.$roomCode)), 46, ''), '-');
        $code = $base;
        for ($n = 2; static::query()->where('code', $code)->whereKeyNot($ignoreAreaId)->exists(); $n++) {
            $code = "{$base}-{$n}";
        }

        return $code;
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /** The building's current name; the old free-text `building` column is only a fallback for rooms not linked yet. */
    public function buildingName(): ?string
    {
        return $this->building()->value('name') ?? ($this->attributes['building'] ?? null);
    }

    public function personInCharge(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_in_charge_id');
    }

    public function floorPlans(): HasMany
    {
        return $this->hasMany(FloorPlan::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function sensorNodes(): HasMany
    {
        return $this->hasMany(SensorNode::class);
    }

    public function safetyDrills(): HasMany
    {
        return $this->hasMany(SafetyDrill::class);
    }

    public function floorPlanFeatures(): HasMany
    {
        return $this->hasMany(FloorPlanFeature::class);
    }

    /** Rooms people still use: a removed building takes its rooms out of every list. */
    public function scopeInUse(Builder $query): Builder
    {
        return $query->whereDoesntHave('building', fn (Builder $building) => $building->where('status', 'Inactive'));
    }
}
