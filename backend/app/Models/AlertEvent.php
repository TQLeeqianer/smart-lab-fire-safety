<?php

namespace App\Models;

use App\Services\RollCallService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class AlertEvent extends Model
{
    protected $fillable = ['node_id', 'sensor_reading_id', 'threshold_snapshot', 'alert_type', 'severity_level', 'alert_status', 'source', 'triggered_at', 'resolved_at', 'resolved_by', 'resolution_type', 'resolution_remarks', 'escalated_at'];

    protected static function booted(): void
    {
        // A fire alert in a building with an assembly point starts its roll call straight away.
        static::created(fn (AlertEvent $alert) => app(RollCallService::class)->startForAlert($alert));
    }

    protected function casts(): array
    {
        return ['triggered_at' => 'datetime', 'resolved_at' => 'datetime', 'escalated_at' => 'datetime', 'threshold_snapshot' => 'array'];
    }

    public function rollCall(): HasOne
    {
        return $this->hasOne(RollCall::class, 'alert_event_id')->latestOfMany();
    }

    public function sensorNode(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }

    public function triggerReading(): BelongsTo
    {
        return $this->belongsTo(SensorReading::class, 'sensor_reading_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function acknowledgements(): HasMany
    {
        return $this->hasMany(AlertAcknowledgement::class, 'alert_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'alert_id');
    }

    public function lossClaim(): HasOne
    {
        return $this->hasOne(LossClaim::class, 'alert_event_id');
    }

    public function assetSnapshots(): HasMany
    {
        return $this->hasMany(AlertAssetSnapshot::class, 'alert_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(AlertReceipt::class, 'alert_id');
    }

    public function safetyDrill(): HasOne
    {
        return $this->hasOne(SafetyDrill::class);
    }

    /** Demo and drill alerts stay visible on the alerts page but never count as real incidents. */
    public function scopeFromDevices(Builder $query): Builder
    {
        return $query->where('source', '!=', 'simulation');
    }

    /** Open alerts first, most severe first, then newest; closed alerts after them, newest first. */
    public function scopeMostUrgentFirst(Builder $query): Builder
    {
        return $query
            ->orderByRaw("case when alert_status in ('New', 'Acknowledged') then case severity_level when 'Critical' then 0 when 'High' then 1 when 'Warning' then 2 else 3 end else 4 end")
            ->latest('triggered_at');
    }

    /** Filters by calendar dates in the operational timezone, matching the report exports. */
    public function scopeTriggeredBetweenOperationalDates(Builder $query, ?string $startDate, ?string $endDate): Builder
    {
        return $query
            ->when($startDate, fn (Builder $query, string $date) => $query->where('triggered_at', '>=', self::operationalDayStart($date)))
            ->when($endDate, fn (Builder $query, string $date) => $query->where('triggered_at', '<', self::operationalDayStart($date)->addDay()));
    }

    public static function operationalDayStart(string $date): Carbon
    {
        return Carbon::parse($date, config('app.operational_timezone'))->startOfDay()->utc();
    }
}
