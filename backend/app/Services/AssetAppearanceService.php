<?php

namespace App\Services;

use App\Models\AssetType;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Storage;

/**
 * How each asset type looks in the 3D room. Choices live in system settings so no schema change is needed;
 * a type without a saved choice falls back to the default shape for its category.
 */
final class AssetAppearanceService
{
    public const SETTING_KEY = 'asset_type_appearances';

    public const SHAPES = [
        'drum' => 'Chemical drums',
        'rack' => 'Server rack',
        'extinguisher' => 'Fire extinguisher',
        'bench' => 'Bench equipment',
        'cabinet' => 'Storage cabinet',
        'cylinder' => 'Gas cylinder',
        'fume_hood' => 'Fume hood',
        'bin' => 'Round bin / container',
        'box' => 'Generic box',
        'animal' => 'Animal (cat)',
    ];

    public const SHAPE_COLORS = [
        'drum' => '#2F6FD6',
        'rack' => '#2B2F38',
        'extinguisher' => '#D70015',
        'bench' => '#8F9AA0',
        'cabinet' => '#C9A227',
        'cylinder' => '#3A8F5C',
        'fume_hood' => '#B8C2CC',
        'bin' => '#5B6168',
        'box' => '#8F9AA0',
        'animal' => '#D9893F',
    ];

    private const CATEGORY_SHAPES = [
        'Chemical' => 'drum',
        'Electrical / IT' => 'rack',
        'Safety Equipment' => 'extinguisher',
        'Laboratory Equipment' => 'bench',
    ];

    /** Category and default risk for a type created straight from a photo, so a beginner only picks the shape. */
    private const SHAPE_CATEGORIES = [
        'drum' => ['Chemical', 'High'],
        'cylinder' => ['Chemical', 'High'],
        'rack' => ['Electrical / IT', 'High'],
        'extinguisher' => ['Safety Equipment', 'Low'],
        'bench' => ['Laboratory Equipment', 'Medium'],
        'fume_hood' => ['Laboratory Equipment', 'Medium'],
    ];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $loaded = null;

    /** @return array{shape: string, color: string, photoPath: string|null, custom: bool} */
    public function forType(?AssetType $type, ?string $legacyCategory = null): array
    {
        $saved = $type ? ($this->all()[(string) $type->id] ?? null) : null;
        if (is_array($saved) && isset(self::SHAPES[$saved['shape'] ?? ''])) {
            return [
                'shape' => $saved['shape'],
                'color' => $this->validColor($saved['color'] ?? null) ?? self::SHAPE_COLORS[$saved['shape']],
                'photoPath' => $saved['photo_path'] ?? null,
                'custom' => true,
            ];
        }

        // A kind named after an animal looks like one, not like a box of equipment.
        if ($type && preg_match('/\b(animal|cat|kitten|dog|mouse|mice|rat|rabbit|pet)s?\b/i', $type->name)) {
            return ['shape' => 'animal', 'color' => self::SHAPE_COLORS['animal'], 'photoPath' => is_array($saved) ? ($saved['photo_path'] ?? null) : null, 'custom' => false];
        }

        return $this->defaultFor($type?->category ?? $legacyCategory) + ['photoPath' => is_array($saved) ? ($saved['photo_path'] ?? null) : null, 'custom' => false];
    }

    /** @return array{shape: string, color: string} */
    public function defaultFor(?string $category): array
    {
        $shape = self::CATEGORY_SHAPES[$category ?? ''] ?? 'box';

        return ['shape' => $shape, 'color' => self::SHAPE_COLORS[$shape]];
    }

    /** @return array{category: string, risk: string} */
    public function categoryForShape(string $shape): array
    {
        [$category, $risk] = self::SHAPE_CATEGORIES[$shape] ?? ['General', 'Low'];

        return ['category' => $category, 'risk' => $risk];
    }

    /** @return array<string, array{shape?: string|null, color?: string|null, photo_path?: string|null}> */
    public function all(): array
    {
        if ($this->loaded === null) {
            $value = SystemSetting::settingValue(self::SETTING_KEY, []);
            $this->loaded = is_array($value) ? $value : [];
        }

        return $this->loaded;
    }

    /** An empty shape keeps the category default but still remembers the photo. */
    public function save(AssetType $type, ?string $shape, ?string $color, ?string $photoPath, ?int $updatedBy = null): void
    {
        $all = $this->all();
        $previousPhoto = $all[(string) $type->id]['photo_path'] ?? null;
        if ($previousPhoto && $previousPhoto !== $photoPath) {
            Storage::disk('public')->delete($previousPhoto);
        }
        $shape = isset(self::SHAPES[$shape ?? '']) ? $shape : null;
        if ($shape === null && $photoPath === null) {
            unset($all[(string) $type->id]);
        } else {
            $all[(string) $type->id] = [
                'shape' => $shape,
                'color' => $shape ? ($this->validColor($color) ?? self::SHAPE_COLORS[$shape]) : null,
                'photo_path' => $photoPath,
            ];
        }
        SystemSetting::putValue(self::SETTING_KEY, $all, false, $updatedBy);
        $this->loaded = $all;
    }

    public function forget(AssetType $type, ?int $updatedBy = null): void
    {
        $all = $this->all();
        if (! isset($all[(string) $type->id])) {
            return;
        }
        if ($photo = $all[(string) $type->id]['photo_path'] ?? null) {
            Storage::disk('public')->delete($photo);
        }
        unset($all[(string) $type->id]);
        SystemSetting::putValue(self::SETTING_KEY, $all, false, $updatedBy);
        $this->loaded = $all;
    }

    public function validColor(?string $color): ?string
    {
        return is_string($color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) ? strtoupper($color) : null;
    }
}
