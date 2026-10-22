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
    protected $fillable = ['building_id', 'name', 'token'];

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
