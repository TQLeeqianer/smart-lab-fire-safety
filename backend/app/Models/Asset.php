<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Asset extends Model
{
    use SoftDeletes;

    protected $fillable = ['node_id', 'area_id', 'asset_type_id', 'asset_code', 'floor_plan_zone_id', 'asset_name', 'asset_type', 'location', 'estimated_value', 'purchase_date', 'contents', 'asset_status', 'map_x', 'map_y'];

    protected function casts(): array
    {
        return ['estimated_value' => 'decimal:2', 'purchase_date' => 'date', 'map_x' => 'float', 'map_y' => 'float'];
    }

    public function sensorNode(): BelongsTo
    {
        return $this->belongsTo(SensorNode::class, 'node_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function assetType(): BelongsTo
    {
        return $this->belongsTo(AssetType::class);
    }

    public function floorPlanZone(): BelongsTo
    {
        return $this->belongsTo(FloorPlanZone::class);
    }

    public function fireChecks(): HasMany
    {
        return $this->hasMany(FireEquipmentCheck::class);
    }

    public function latestFireCheck(): HasOne
    {
        return $this->hasOne(FireEquipmentCheck::class)->latestOfMany('checked_at');
    }

    public static function nextCodeFor(AssetType $type): string
    {
        if (! $type->type_code) {
            $categoryCode = Str::upper(Str::substr(Str::of($type->category)->ascii()->replaceMatches('/[^A-Za-z0-9]+/', '')->toString(), 0, 4));
            $baseTypeCode = $categoryCode.'-'.Str::upper(Str::substr(Str::of($type->name)->ascii()->replaceMatches('/[^A-Za-z0-9]+/', '')->toString(), 0, 4));
            // Short codes collide easily (Flammable Chemical and Flammable Liquid are both CHEM-FLAM), so add a number like the migration does.
            $typeCode = $baseTypeCode;
            for ($suffix = 2; AssetType::query()->whereKeyNot($type->id)->where('type_code', $typeCode)->exists(); $suffix++) {
                $typeCode = $baseTypeCode.$suffix;
            }
            $type->update(['category_code' => $categoryCode, 'type_code' => $typeCode]);
        }
        $prefix = $type->type_code.'-';
        $sequence = static::withTrashed()
            ->where('asset_code', 'like', $prefix.'%')
            ->pluck('asset_code')
            ->map(fn (string $code): string => substr($code, strlen($prefix)))
            ->filter(fn (string $number): bool => ctype_digit($number))
            ->map(fn (string $number): int => (int) $number)
            ->max() ?? 0;

        return sprintf('%s%03d', $prefix, $sequence + 1);
    }

    /** Leaves out equipment in a removed building. */
    public function scopeInUse(Builder $query): Builder
    {
        return $query->whereDoesntHave('area.building', fn (Builder $building) => $building->where('status', 'Inactive'));
    }
}
