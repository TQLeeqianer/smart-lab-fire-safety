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
    protected $fillable = ['building_id', 'name', 'token', 'latitude', 'longitude', 'radius_m', 'backup_name', 'backup_latitude', 'backup_longitude'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'radius_m' => 'integer', 'backup_latitude' => 'float', 'backup_longitude' => 'float'];
    }

    /** Whether a phone's GPS fix puts it at this point, allowing for how unsure the fix is. */
    public function contains(?float $latitude, ?float $longitude, ?int $accuracy = null, bool $backup = false): bool
    {
        $centreLat = $backup ? $this->backup_latitude : $this->latitude;
        $centreLng = $backup ? $this->backup_longitude : $this->longitude;
        if ($centreLat === null || $centreLng === null || $latitude === null || $longitude === null) {
            return false;
        }
        $metres = 6371000 * 2 * asin(sqrt(sin(deg2rad($latitude - $centreLat) / 2) ** 2
            + cos(deg2rad($centreLat)) * cos(deg2rad($latitude)) * sin(deg2rad($longitude - $centreLng) / 2) ** 2));

        // A fix that is less sure than the point is wide proves nothing.
        return ($accuracy === null || $accuracy <= max(30, $this->radius_m)) && $metres <= $this->radius_m;
    }

    /** Whether a second place is set up for a day this one cannot be used. */
    public function hasBackup(): bool
    {
        return filled($this->backup_name);
    }

    /** Where to send people right now: the backup once a running roll call was moved there, otherwise this point. */
    public function currentName(): string
    {
        $call = $this->activeRollCall;

        return $call?->moved_to_backup_at !== null && $this->hasBackup() ? $this->backup_name : $this->name;
    }

    /** Whether a running roll call sent everyone to the backup instead. */
    public function isClosedNow(): bool
    {
        return $this->currentName() !== $this->name;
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
