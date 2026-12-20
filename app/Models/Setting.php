<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const CacheKey = 'app-settings';

    /**
     * Default values used when a setting has not been saved yet.
     *
     * @var array<string, string>
     */
    public const Defaults = [
        'organization_name' => 'Universitas Muhammadiyah Kendari',
        'organization_short_name' => 'UM Kendari',
        'organization_address' => '',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = Cache::rememberForever(self::CacheKey, fn (): array => self::query()->pluck('value', 'key')->all());

        return ($all[$key] ?? null) ?: ($default ?? (self::Defaults[$key] ?? null));
    }

    public static function put(string $key, ?string $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CacheKey);
    }
}
