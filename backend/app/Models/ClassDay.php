<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One date of a weekly class that differs from the timetable: the lecturer is on leave, covered, or was asked. */
class ClassDay extends Model
{
    protected $fillable = ['lab_class_id', 'date', 'status', 'substitute_id', 'changed_by', 'asked_at', 'escalated_at'];

    protected function casts(): array
    {
        return ['date' => 'date', 'asked_at' => 'datetime', 'escalated_at' => 'datetime'];
    }

    public function labClass(): BelongsTo
    {
        return $this->belongsTo(LabClass::class);
    }

    public function substitute(): BelongsTo
    {
        return $this->belongsTo(User::class, 'substitute_id');
    }
}
