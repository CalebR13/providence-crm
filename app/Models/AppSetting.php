<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    public const SCHOOL_YEAR_STARTS_ON = 'school_year_starts_on';

    protected $fillable = ['key', 'value'];

    private static array $cache = [];

    public static function get(string $key, ?string $default = null): ?string
    {
        if (! array_key_exists($key, self::$cache)) {
            self::$cache[$key] = self::query()->where('key', $key)->value('value');
        }

        return self::$cache[$key] ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        self::$cache[$key] = $value;
    }

    public static function schoolYearStartsOn(): string
    {
        return self::get(self::SCHOOL_YEAR_STARTS_ON, '08-01') ?: '08-01';
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
