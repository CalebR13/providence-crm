<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class LocalDateTime
{
    public static function timezone(): string
    {
        return config('app.display_timezone', 'America/Chicago');
    }

    public static function fromInput(?string $value): ?CarbonInterface
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value, self::timezone())->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function fromDateInput(?string $value): ?CarbonInterface
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value, config('app.timezone', 'UTC'))->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function inputValue(mixed $value): ?string
    {
        return self::local($value)?->format('Y-m-d\TH:i');
    }

    public static function storedDateInputValue(mixed $value): ?string
    {
        return self::storedDate($value)?->format('Y-m-d');
    }

    public static function format(mixed $value, string $format = 'M j, Y g:i A'): ?string
    {
        return self::local($value)?->format($format);
    }

    public static function formatStoredDate(mixed $value, string $format = 'M j, Y'): ?string
    {
        return self::storedDate($value)?->format($format);
    }

    public static function todayDateString(): string
    {
        return Carbon::now(self::timezone())->toDateString();
    }

    public static function startOfTodayUtc(): CarbonInterface
    {
        return Carbon::now(self::timezone())->startOfDay()->utc();
    }

    public static function local(mixed $value): ?CarbonInterface
    {
        if (! $value) {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->copy()->timezone(self::timezone());
        }

        return Carbon::parse($value, config('app.timezone', 'UTC'))->timezone(self::timezone());
    }

    public static function storedDate(mixed $value): ?CarbonInterface
    {
        if (! $value) {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->copy()->timezone(config('app.timezone', 'UTC'));
        }

        return Carbon::parse($value, config('app.timezone', 'UTC'));
    }
}
