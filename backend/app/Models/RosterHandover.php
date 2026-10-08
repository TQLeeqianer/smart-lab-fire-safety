<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RosterHandover extends Model
{
    protected $fillable = ['duty_roster_id', 'from_user_id', 'to_user_id', 'notes', 'accepted_at'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function roster(): BelongsTo
    {
        return $this->belongsTo(DutyRoster::class, 'duty_roster_id');
    }
}
