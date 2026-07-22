<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DutyRoster extends Model
{
    protected $fillable = ['user_id', 'shift_date', 'start_time', 'end_time', 'roster_status'];

    protected function casts(): array
    {
        return ['shift_date' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
