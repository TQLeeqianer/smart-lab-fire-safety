<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One fire's losses, checked item by item, and what can be claimed from the insurance. */
class LossClaim extends Model
{
    public const STATUSES = ['Checking', 'Sent', 'Paid'];

    protected $fillable = ['alert_event_id', 'area_id', 'insurance_policy_id', 'status', 'incident_at', 'what_happened', 'created_by', 'submitted_at', 'settled_amount'];

    protected function casts(): array
    {
        return ['incident_at' => 'datetime', 'submitted_at' => 'datetime', 'settled_amount' => 'float'];
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(AlertEvent::class, 'alert_event_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(InsurancePolicy::class, 'insurance_policy_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LossClaimItem::class)->orderBy('name');
    }

    /**
     * The sums: what was lost, what must be bought again, and what the insurance pays
     * (the loss up to the sum insured, less the excess).
     *
     * @return array{items: int, checked: int, lost: float, rebuy: float, repair: float, claim: float, excess: float, capped: bool}
     */
    public function totals(): array
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $rebuy = (float) $items->whereIn('condition', LossClaimItem::REBUY)->sum('value');
        $repair = (float) $items->where('condition', 'repairable')->sum(fn (LossClaimItem $item) => $item->repair_cost ?? 0);
        $lost = $rebuy + $repair;
        $policy = $this->policy;
        $covered = $policy ? min($lost, $policy->sum_insured) : $lost;
        $excess = (float) ($policy?->excess ?? 0);

        return [
            'items' => $items->count(),
            'checked' => $items->where('condition', '!=', 'unchecked')->count(),
            'lost' => round($lost, 2),
            'rebuy' => round($rebuy, 2),
            'repair' => round($repair, 2),
            'claim' => round(max(0, $covered - $excess), 2),
            'excess' => $excess,
            'capped' => $policy !== null && $lost > $policy->sum_insured,
        ];
    }
}
