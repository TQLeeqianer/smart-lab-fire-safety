<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class HotWorkPermit extends Model
{
    protected $fillable = ['area_id', 'work', 'done_by', 'issued_by', 'starts_at', 'ends_at', 'fire_watch_minutes', 'precautions', 'cancelled_at', 'signed_off_at', 'signed_off_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'precautions' => 'array', 'cancelled_at' => 'datetime', 'signed_off_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }

    public function watchEndsAt(): Carbon
    {
        return $this->ends_at->copy()->addMinutes($this->fire_watch_minutes);
    }

    /** scheduled, active, fire watch, sign off (watch over, nobody signed), done or cancelled. */
    public function status(?Carbon $at = null): string
    {
        $at ??= now();

        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->signed_off_at !== null => 'done',
            $at->lt($this->starts_at) => 'scheduled',
            $at->lt($this->ends_at) => 'active',
            $at->lt($this->watchEndsAt()) => 'fire watch',
            default => 'sign off',
        };
    }

    /** Permits whose work or fire watch covers the moment, in the given room. */
    public function scopeCovering(Builder $query, int $areaId, Carbon $at): Builder
    {
        return $query->where('area_id', $areaId)
            ->whereNull('cancelled_at')
            ->where('starts_at', '<=', $at)
            ->whereRaw('ends_at >= ?', [$at->copy()->subMinutes(120)])
            ->orderByDesc('starts_at');
    }
}
