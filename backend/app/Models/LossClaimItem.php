<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item of a claim, as it was found after the fire. */
class LossClaimItem extends Model
{
    public const CONDITIONS = [
        'unchecked' => 'Not checked',
        'destroyed' => 'Destroyed',
        'repairable' => 'Can repair',
        'used_up' => 'Used up',
        'fine' => 'Fine',
    ];

    /** Conditions that mean buying the item again. */
    public const REBUY = ['destroyed', 'used_up'];

    protected $fillable = ['loss_claim_id', 'asset_id', 'name', 'kind', 'asset_code', 'contents', 'purchase_date', 'value', 'condition', 'repair_cost', 'note', 'photo_path', 'checked_by', 'checked_at'];

    protected function casts(): array
    {
        return ['purchase_date' => 'date', 'value' => 'float', 'repair_cost' => 'float', 'checked_at' => 'datetime'];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(LossClaim::class, 'loss_claim_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    /** What this item costs the lab: its value if it must be bought again, the repair if it can be fixed. */
    public function loss(): float
    {
        return match ($this->condition) {
            'destroyed', 'used_up' => (float) $this->value,
            'repairable' => (float) ($this->repair_cost ?? 0),
            default => 0.0,
        };
    }
}
