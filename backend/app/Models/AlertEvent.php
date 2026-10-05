<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AlertEvent extends Model
{
    protected $fillable = ['node_id', 'sensor_reading_id', 'threshold_snapshot', 'alert_type', 'severity_level', 'alert_status', 'source', 'triggered_at', 'resolved_at', 'resolved_by', 'resolution_type', 'resolution_remarks'];

    protected function casts(): array
    {
        return ['triggered_at' => 'datetime', 'resolved_at' => 'datetime', 'threshold_snapshot' => 'array'];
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
}
