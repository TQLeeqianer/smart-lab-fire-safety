<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScheduledReport extends Model
{
    protected $fillable = ['created_by', 'name', 'frequency', 'format', 'recipient_email', 'node_id', 'last_sent_on', 'is_active'];

    protected function casts(): array
    {
        return ['last_sent_on' => 'date', 'is_active' => 'boolean'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sensorNode(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ScheduledReportRun::class);
    }
}
