<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One fire's losses, checked item by item, and what can be claimed from the insurance. */
class LossClaim extends Model
{
    public const STATUSES = ['Checking', 'Sent', 'Paid'];

    protected $fillable = ['alert_event_id', 'area_id', 'insurance_policy_id', 'status', 'incident_at', 'what_happened', 'cause', 'premises_occupied', 'police_station', 'police_report_no', 'bomba_station', 'bomba_report_no', 'insurer_notified_on', 'insurer_claim_no', 'other_insurance', 'created_by', 'submitted_at', 'settled_amount'];

    protected function casts(): array
    {
        return ['incident_at' => 'datetime', 'submitted_at' => 'datetime', 'settled_amount' => 'float', 'insurer_notified_on' => 'date', 'premises_occupied' => 'boolean'];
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

    /** The papers in the order an insurer reads them: police report, Bomba report, invoices, quotations, others. */
    public function documentsInOrder(): \Illuminate\Support\Collection
    {
        $order = array_flip(array_keys(LossClaimDocument::KINDS));

        return $this->documents->sortBy(fn (LossClaimDocument $document) => [$order[$document->kind] ?? 99, $document->id])->values();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(LossClaimDocument::class)->orderBy('id');
    }

    public function reference(): string
    {
        return 'CL-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** Fire policies in Malaysia want the written claim within 14 to 15 days of the fire; we use the earlier. */
    public const CLAIM_DAYS = 14;

    public function claimDueOn(): ?\Illuminate\Support\Carbon
    {
        return $this->incident_at?->copy()->local()->startOfDay()->addDays(self::CLAIM_DAYS);
    }

    /**
     * The sums: what was lost, what must be bought again, and what the insurance pays
     * (the loss, cut by the average clause when under-insured, up to the sum insured, less the excess).
     *
     * @return array{items: int, checked: int, lost: float, rebuy: float, repair: float, claim: float, excess: float, capped: bool, average: float, after_average: float}
     */
    public function totals(): array
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $rebuy = (float) $items->whereIn('condition', LossClaimItem::REBUY)->sum('value');
        $repair = (float) $items->where('condition', 'repairable')->sum(fn (LossClaimItem $item) => $item->repair_cost ?? 0);
        $lost = $rebuy + $repair;
        $policy = $this->policy;
        $average = $policy?->averageRatio() ?? 1.0;
        $afterAverage = $lost * $average;
        $covered = $policy ? min($afterAverage, $policy->sum_insured) : $lost;
        $excess = (float) ($policy?->excess ?? 0);

        return [
            'items' => $items->count(),
            'checked' => $items->where('condition', '!=', 'unchecked')->count(),
            'lost' => round($lost, 2),
            'rebuy' => round($rebuy, 2),
            'repair' => round($repair, 2),
            'claim' => round(max(0, $covered - $excess), 2),
            'excess' => $excess,
            'capped' => $policy !== null && $afterAverage > $policy->sum_insured,
            'average' => round($average, 4),
            'after_average' => round($afterAverage, 2),
        ];
    }
}
