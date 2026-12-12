<?php

namespace App\Models;

use App\Services\RoomSignInService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone who signed in at a lab door, until they sign out. */
class RoomPresence extends Model
{
    protected $fillable = ['area_id', 'user_id', 'lab_class_id', 'device', 'name', 'latitude', 'longitude', 'accuracy_m', 'signed_in_at', 'signed_out_at', 'signed_out_by'];

    protected function casts(): array
    {
        return ['signed_in_at' => 'datetime', 'signed_out_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float', 'accuracy_m' => 'integer'];
    }

    public function labClass(): BelongsTo
    {
        return $this->belongsTo(LabClass::class);
    }

    /** Still signed in. People forget to sign out, so a sign-in older than a working day no longer counts. */
    public function scopeInside(Builder $query): Builder
    {
        return $query->whereNull('signed_out_at')->where('signed_in_at', '>', now()->subHours(RoomSignInService::FORGOTTEN_AFTER_HOURS));
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
