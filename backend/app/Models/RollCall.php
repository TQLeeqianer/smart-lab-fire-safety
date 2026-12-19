<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One headcount at an assembly point, started by a fire alert or by hand. */
class RollCall extends Model
{
    protected $fillable = ['muster_point_id', 'alert_event_id', 'started_by', 'ended_by', 'practice', 'started_at', 'ended_at', 'moved_to_backup_at', 'moved_by'];

    protected function casts(): array
    {
        return ['practice' => 'boolean', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'moved_to_backup_at' => 'datetime'];
    }

    public function musterPoint(): BelongsTo
    {
        return $this->belongsTo(MusterPoint::class);
    }

    /** Whether everyone was sent to the backup assembly point because the main one could not be used. */
    public function movedToBackup(): bool
    {
        return $this->moved_to_backup_at !== null && (bool) $this->musterPoint?->hasBackup();
    }

    /** Where people are going for this roll call: the backup point once it was moved, otherwise the main one. */
    public function assemblyName(): ?string
    {
        return $this->movedToBackup() ? $this->musterPoint->backup_name : $this->musterPoint?->name;
    }

    /** Whether a phone's GPS fix puts it at the place people are going for this roll call. */
    public function atAssembly(?float $latitude, ?float $longitude, ?int $accuracy = null): bool
    {
        return (bool) $this->musterPoint?->contains($latitude, $longitude, $accuracy, $this->movedToBackup());
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(AlertEvent::class, 'alert_event_id');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function checkIns(): HasMany
    {
        return $this->hasMany(RollCallCheckIn::class);
    }
}
