<?php

namespace App\Models;

use Database\Factories\SafetyDrillTaskEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SafetyDrillTaskEvent extends Model
{
    /** @use HasFactory<SafetyDrillTaskEventFactory> */
    use HasFactory;

    protected $fillable = [
        'safety_drill_id', 'safety_drill_task_id', 'previous_status', 'new_status', 'actor_id',
        'occurred_at', 'note_snapshot',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function drill(): BelongsTo
    {
        return $this->belongsTo(SafetyDrill::class, 'safety_drill_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(SafetyDrillTask::class, 'safety_drill_task_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
