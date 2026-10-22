<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class FloorPlan extends Model
{
    public const STATUS_DRAFT = 'Draft';

    public const STATUS_PUBLISHED = 'Published';

    protected $fillable = ['building_id', 'area_id', 'name', 'floor_label', 'location', 'image_path', 'scan_source', 'status', 'created_by'];

    /** A plan is either a draft only managers see, or published to everyone; the old "Ready" step now counts as a draft. */
    public function setStatusAttribute(?string $value): void
    {
        $this->attributes['status'] = $value === self::STATUS_PUBLISHED ? self::STATUS_PUBLISHED : self::STATUS_DRAFT;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function zones(): HasMany
    {
        return $this->hasMany(FloorPlanZone::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function safetyDrills(): HasMany
    {
        return $this->hasMany(SafetyDrill::class);
    }

    public function features(): HasMany
    {
        return $this->hasMany(FloorPlanFeature::class);
    }

    public function coversArea(Area $area): bool
    {
        return self::query()->whereKey($this->id)->coveringArea($area)->exists();
    }

    public function scopeCoveringArea(Builder $query, Area $area): Builder
    {
        return $query->where(fn (Builder $plans) => $plans
            ->where('area_id', $area->id)
            ->orWhere(fn (Builder $buildingPlans) => $buildingPlans
                ->whereNull('area_id')
                ->where('building_id', $area->building_id)
                ->whereHas('zones', fn (Builder $zones) => $zones->where('area_id', $area->id))));
    }

    /**
     * The one plan a room's twin pages show and edit: a shared floor plan that already maps this room first,
     * then the building plan for the room's floor, and only then a legacy plan made for the room alone.
     */
    public static function resolveForArea(Area $area, ?User $user = null): ?self
    {
        $visible = fn (Builder $query): Builder => $user ? $query->visibleTo($user) : $query;

        $plan = $visible(self::query()->coveringArea($area)->whereNull('area_id'))->latest()->first();
        if (! $plan && $area->building_id !== null) {
            $plan = $visible(self::query()->where('building_id', $area->building_id)->whereNull('area_id'))
                ->when($area->floor !== null, fn (Builder $query) => $query->where(fn (Builder $floors) => $floors
                    ->where('floor_label', $area->floor)
                    ->orWhereNull('floor_label')))
                ->latest()->first();
        }

        return $plan ?? $visible(self::query()->where('area_id', $area->id))->latest()->first();
    }

    /** Zones that belong to one area on this plan: all of them on an area plan, the area's own plus shared exits on a building plan. */
    public function zonesForArea(Area $area): HasMany
    {
        return $this->zones()->when((int) $this->area_id !== (int) $area->id, fn ($query) => $query->where(fn ($zones) => $zones
            ->where('area_id', $area->id)
            ->orWhere('zone_type', FloorPlanZone::TYPE_EXIT)));
    }

    /**
     * The part of the image a room's own twin shows: its confirmed outline on a shared floor plan plus a margin,
     * as normalised x, y, width and height. Null shows the whole image (room-only plans or rooms not outlined yet).
     *
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    public function viewportForArea(Area $area, float $margin = 0.06): ?array
    {
        if ($this->area_id !== null) {
            return null;
        }
        $points = collect($this->zones()
            ->where('area_id', $area->id)
            ->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->first()?->polygon ?? []);
        if ($points->count() < 3) {
            return null;
        }
        $left = max(0, $points->min(0) - $margin);
        $top = max(0, $points->min(1) - $margin);
        $width = min(1, $points->max(0) + $margin) - $left;
        $height = min(1, $points->max(1) + $margin) - $top;

        return $width > 0.02 && $height > 0.02 && ($width < 0.98 || $height < 0.98)
            ? ['x' => round($left, 4), 'y' => round($top, 4), 'w' => round($width, 4), 'h' => round($height, 4)]
            : null;
    }

    /** Width divided by height of the stored image, used to keep overlays and 3D rooms in proportion; null when the image can't be read. */
    public function imageAspectRatio(): ?float
    {
        if (! $this->image_path) {
            return null;
        }

        return once(function (): ?float {
            $path = Storage::disk('public')->path($this->image_path);
            $size = is_file($path) ? @getimagesize($path) : false;

            return $size && $size[0] > 0 && $size[1] > 0 ? round($size[0] / $size[1], 4) : null;
        });
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission('settings.manage')
            ? $query
            : $query->where('status', 'Published');
    }
}
