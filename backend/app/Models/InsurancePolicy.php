<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The lab's fire insurance: what a claim is paid up to, and the excess the lab pays itself. */
class InsurancePolicy extends Model
{
    protected $fillable = ['insurer', 'insured_name', 'policy_number', 'sum_insured', 'property_value', 'excess', 'starts_on', 'ends_on', 'contact'];

    protected function casts(): array
    {
        return ['sum_insured' => 'float', 'property_value' => 'float', 'excess' => 'float', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public static function current(): ?self
    {
        return self::query()->latest('id')->first();
    }

    public function coversToday(): bool
    {
        return $this->covers(today());
    }

    public function covers(?\DateTimeInterface $day): bool
    {
        if (! $day) {
            return true;
        }
        $day = \Illuminate\Support\Carbon::instance($day)->startOfDay();

        return (! $this->starts_on || $this->starts_on->lte($day)) && (! $this->ends_on || $this->ends_on->gte($day));
    }

    /**
     * The average clause: when everything the policy covers is worth more than the sum insured, the lab is its own
     * insurer for the difference and the insurer pays only that share of each loss. 1.0 when fully insured.
     */
    public function averageRatio(): float
    {
        $value = (float) ($this->property_value ?? 0);

        return $value > $this->sum_insured && $value > 0 ? $this->sum_insured / $value : 1.0;
    }
}
