<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** The QR code on a lab door. The token in its link is the only key to the sign-in page. */
class DoorCode extends Model
{
    protected $fillable = ['area_id', 'token'];

    protected static function booted(): void
    {
        static::creating(fn (DoorCode $code) => $code->token ??= Str::random(24));
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function signInUrl(?string $base = null): string
    {
        return rtrim($base ?? url('/'), '/').'/door/'.$this->token;
    }
}
