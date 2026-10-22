<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone telling the team they reached the assembly point, or that they need help. */
class RollCallCheckIn extends Model
{
    protected $fillable = ['roll_call_id', 'user_id', 'device', 'name', 'room', 'needs_help', 'checked_in_at'];

    protected function casts(): array
    {
        return ['needs_help' => 'boolean', 'checked_in_at' => 'datetime'];
    }

    public function rollCall(): BelongsTo
    {
        return $this->belongsTo(RollCall::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
