<?php

namespace App\Models;

use Database\Factories\SafetyDrillFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SafetyDrill extends Model
{
    /** @use HasFactory<SafetyDrillFactory> */
    use HasFactory;

    public const SCENARIO_HIGH_TEMPERATURE = 'high_temperature';

    public const SCENARIO_HIGH_SMOKE = 'high_smoke';

    public const SCENARIO_FLAME_DETECTED = 'flame_detected';

    public const SCENARIO_SENSOR_OFFLINE = 'sensor_offline';

    public const STATUS_DRAFT = 'Draft';

    public const STATUS_READY = 'Ready';

    public const STATUS_RUNNING = 'Running';

    public const STATUS_COMPLETED = 'Completed';

    public const STATUS_CANCELLED = 'Cancelled';

    public const SOURCE_SIMULATION = 'simulation';

    protected $fillable = [
        'reference', 'area_id', 'floor_plan_id', 'alert_event_id', 'scenario', 'status', 'source',
        'scenario_snapshot', 'training_profile_snapshot', 'scorecard_snapshot', 'demo_rating',
        'resolution_outcome', 'resolution_remarks', 'created_by', 'started_by', 'completed_by',
        'cancelled_by', 'started_at', 'completed_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'scenario_snapshot' => 'array',
            'training_profile_snapshot' => 'array',
            'scorecard_snapshot' => 'array',
            'demo_rating' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function floorPlan(): BelongsTo
    {
        return $this->belongsTo(FloorPlan::class);
    }

    public function alertEvent(): BelongsTo
    {
        return $this->belongsTo(AlertEvent::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(SafetyDrillTask::class)->orderBy('sequence');
    }

    public function taskEvents(): HasMany
    {
        return $this->hasMany(SafetyDrillTaskEvent::class);
    }
}
