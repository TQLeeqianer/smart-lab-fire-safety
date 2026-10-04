<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AlertEvent extends Model
{
    protected $fillable = ['node_id', 'alert_type', 'severity_level', 'alert_status', 'triggered_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['triggered_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function sensorNode(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }

    public function acknowledgements(): HasMany
    {
        return $this->hasMany(AlertAcknowledgement::class, 'alert_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'alert_id');
    }

    public function safetyDrill(): HasOne
    {
        return $this->hasOne(SafetyDrill::class);
    }
}
