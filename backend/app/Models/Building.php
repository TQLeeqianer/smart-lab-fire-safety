<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Building extends Model
{
    protected $fillable = ['code', 'name', 'address_or_block', 'status'];

    public function rooms(): HasMany
    {
        return $this->hasMany(Area::class);
    }

    public function floorPlans(): HasMany
    {
        return $this->hasMany(FloorPlan::class);
    }

    public function musterPoint(): HasOne
    {
        return $this->hasOne(MusterPoint::class);
    }

    /** Removed buildings are kept for their history (status Inactive) but stay out of every list. */
    public function scopeInUse(Builder $query): Builder
    {
        return $query->where('status', '!=', 'Inactive');
    }
}
