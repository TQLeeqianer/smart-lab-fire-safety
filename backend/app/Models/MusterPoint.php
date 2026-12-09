<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** A building's fire assembly point. Its QR code opens the check-in page; the token in the link is the only key. */
class MusterPoint extends Model
{
    protected $fillable = ['building_id', 'name', 'token', 'latitude', 'longitude', 'radius_m'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'radius_m' => 'integer'];
    }

    /** Whether a phone's GPS fix puts it at this point, allowing for how unsure the fix is. */
    public function contains(?float $latitude, ?float $longitude, ?int $accuracy = null): bool
    {
        if ($this->latitude === null || $this->longitude === null || $latitude === null || $longitude === null) {
            return false;
        }
        $metres = 6371000 * 2 * asin(sqrt(sin(deg2rad($latitude - $this->latitude) / 2) ** 2
            + cos(deg2rad($this->latitude)) * cos(deg2rad($latitude)) * sin(deg2rad($longitude - $this->longitude) / 2) ** 2));

        // A fix that is less sure than the point is wide proves nothing.
        return ($accuracy === null || $accuracy <= max(30, $this->radius_m)) && $metres <= $this->radius_m;
    }

    protected static function booted(): void
    {
        static::creating(fn (MusterPoint $point) => $point->token ??= Str::random(24));
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function rollCalls(): HasMany
    {
        return $this->hasMany(RollCall::class);
    }

    public function activeRollCall(): HasOne
    {
        return $this->hasOne(RollCall::class)->whereNull('ended_at')->latestOfMany('started_at');
    }

    public function checkInUrl(?string $base = null): string
    {
        return rtrim($base ?? url('/'), '/').'/muster/'.$this->token;
    }
}
