<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One date of a weekly class that differs from the timetable: the lecturer is on leave, covered, or was asked, or the
 * class was moved away from this date (session moved) or onto it (session extra, with its own times).
 */
class ClassDay extends Model
{
    protected $fillable = ['lab_class_id', 'date', 'status', 'session', 'starts_at', 'ends_at', 'moved_to', 'moved_from', 'substitute_id', 'changed_by', 'asked_at', 'escalated_at'];

    protected function casts(): array
    {
        return ['date' => 'date', 'moved_to' => 'date', 'moved_from' => 'date', 'asked_at' => 'datetime', 'escalated_at' => 'datetime'];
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
