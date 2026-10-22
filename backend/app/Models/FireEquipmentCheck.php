<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One monthly look at a fire extinguisher or other piece of fire safety equipment. */
class FireEquipmentCheck extends Model
{
    protected $fillable = ['asset_id', 'checked_by', 'checked_at', 'passed', 'failed_items', 'service_due_on', 'notes'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'passed' => 'boolean', 'failed_items' => 'array', 'service_due_on' => 'date'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
