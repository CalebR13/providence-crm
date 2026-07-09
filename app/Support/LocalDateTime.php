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

        return Carbon::parse($value, self::timezone())->utc();
    }

    public static function inputValue(mixed $value): ?string
    {
        return self::local($value)?->format('Y-m-d\TH:i');
    }

    public static function format(mixed $value, string $format = 'M j, Y g:i A'): ?string
    {
        return self::local($value)?->format($format);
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
}
