<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The last place a person's phone reported during a roll call: GPS and the lab beacon it still hears. */
class RollCallPosition extends Model
{
    public $timestamps = false;

    protected $fillable = ['roll_call_id', 'user_id', 'latitude', 'longitude', 'accuracy_m', 'heard_area_id', 'reported_at'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'accuracy_m' => 'integer', 'reported_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function heardArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'heard_area_id');
    }
}
