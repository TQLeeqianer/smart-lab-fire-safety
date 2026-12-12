<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone telling the team they reached the assembly point, or that they need help. */
class RollCallCheckIn extends Model
{
    protected $fillable = [
        'roll_call_id', 'user_id', 'device', 'name', 'room', 'area_id', 'needs_help', 'source', 'checked_in_at',
        'latitude', 'longitude', 'accuracy_m', 'heard_area_id', 'heard_at', 'answers', 'answered_at',
        'confirmed_by', 'confirmed_at', 'verified_by', 'cancelled_at', 'escalated_at', 'escalations',
    ];

    protected function casts(): array
    {
        return [
            'needs_help' => 'boolean', 'checked_in_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float',
            'heard_at' => 'datetime', 'answers' => 'array', 'answered_at' => 'datetime', 'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime', 'escalated_at' => 'datetime',
        ];
    }

    public function rollCall(): BelongsTo
    {
        return $this->belongsTo(RollCall::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function heardArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'heard_area_id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** A call for help that is still open: not taken back, not answered by a lecturer saying the person is fine. */
    public function isOpenHelp(): bool
    {
        return $this->needs_help && $this->cancelled_at === null;
    }
}
