<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The lab's fire insurance: what a claim is paid up to, and the excess the lab pays itself. */
class InsurancePolicy extends Model
{
    protected $fillable = ['insurer', 'policy_number', 'sum_insured', 'excess', 'starts_on', 'ends_on', 'contact'];

    protected function casts(): array
    {
        return ['sum_insured' => 'float', 'excess' => 'float', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public static function current(): ?self
    {
        return self::query()->latest('id')->first();
    }

    public function coversToday(): bool
    {
        return (! $this->starts_on || $this->starts_on->lte(today())) && (! $this->ends_on || $this->ends_on->gte(today()));
    }
}
