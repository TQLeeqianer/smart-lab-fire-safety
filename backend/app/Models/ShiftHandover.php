<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftHandover extends Model
{
    protected $fillable = ['starts_at', 'ends_at', 'complete', 'summary', 'notes', 'notes_by', 'notes_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'complete' => 'boolean', 'summary' => 'array', 'notes_at' => 'datetime'];
    }

    public function notesAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notes_by');
    }

    /** For example "Wed 21 Oct, 08:00 to 16:00", in operational time. */
    public function label(): string
    {
        $start = $this->starts_at->local();
        $end = $this->ends_at->local();

        return $start->format('D j M, H:i').' to '.($end->isSameDay($start) ? '' : $end->format('D j M, ')).$end->format('H:i');
    }
}
