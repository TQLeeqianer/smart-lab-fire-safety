<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessRequest extends Model
{
    protected $fillable = [
        'full_name', 'email', 'email_normalized', 'phone_number', 'phone_normalized',
        'staff_id', 'staff_id_normalized', 'department', 'status', 'rejection_reason',
        'reviewed_by', 'reviewed_at', 'cooldown_until', 'request_ip_hash',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'cooldown_until' => 'datetime',
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
