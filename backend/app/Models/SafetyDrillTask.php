<?php

namespace App\Models;

use Database\Factories\SafetyDrillTaskFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SafetyDrillTask extends Model
{
    /** @use HasFactory<SafetyDrillTaskFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'Pending';

    public const STATUS_ASSIGNED = 'Assigned';

    public const STATUS_IN_PROGRESS = 'In Progress';

    public const STATUS_COMPLETED = 'Completed';

    public const STATUS_SKIPPED = 'Skipped';

    public const STATUS_UNABLE = 'Unable to Complete';

    protected $fillable = [
        'safety_drill_id', 'sequence', 'code', 'title', 'safety_note', 'required', 'assigned_to',
        'status', 'lock_version', 'assigned_at', 'started_at', 'completed_at', 'outcome_note',
    ];

    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'lock_version' => 'integer',
            'assigned_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function drill(): BelongsTo
    {
        return $this->belongsTo(SafetyDrill::class, 'safety_drill_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SafetyDrillTaskEvent::class)->orderBy('occurred_at');
    }
}
