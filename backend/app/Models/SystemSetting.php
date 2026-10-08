<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $fillable = ['key', 'value', 'is_secret', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'array', 'is_secret' => 'boolean'];
    }

    public static function settingValue(string $key, mixed $default = null): mixed
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    public static function putValue(string $key, mixed $value, bool $isSecret = false, ?int $updatedBy = null): self
    {
        return static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'is_secret' => $isSecret, 'updated_by' => $updatedBy],
        );
    }
}
