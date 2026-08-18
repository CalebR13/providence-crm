<?php

namespace App\Support;

use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;

class PersonPhone
{
    public const FIELDS = ['phone', 'mobile_phone', 'home_phone'];

    public static function normalize(mixed $value): ?string
    {
        return PhoneNumber::normalizeForStorage(is_scalar($value) ? (string) $value : null);
    }

    public static function numbers(Person $person): array
    {
        return collect(self::FIELDS)
            ->mapWithKeys(fn (string $field) => [$field => self::normalize($person->getAttribute($field))])
            ->filter()
            ->all();
    }

    public static function has(Person $person, mixed $value): bool
    {
        $phone = self::normalize($value);

        return $phone !== null && in_array($phone, self::numbers($person), true);
    }

    public static function whereMatches(Builder $query, mixed $value): Builder
    {
        $phone = self::normalize($value);

        if ($phone === null) {
            return $query->whereRaw('1 = 0');
        }

        $values = [$phone];
        if (preg_match('/^\d{10}$/', $phone)) {
            $values[] = '+1'.$phone;
        }

        return $query->where(function (Builder $query) use ($values): void {
            foreach (self::FIELDS as $index => $field) {
                $index === 0 ? $query->whereIn($field, $values) : $query->orWhereIn($field, $values);
            }
        });
    }

    public static function compatibilityAttributes(?Person $person, mixed $value): array
    {
        $phone = self::normalize($value);

        if (! $person || ! in_array($person->getAttribute('preferred_phone_type'), ['mobile', 'home'], true)) {
            return ['phone' => $phone];
        }

        if ($phone === null) {
            return [
                'phone' => null,
                'mobile_phone' => null,
                'home_phone' => null,
                'preferred_phone_type' => null,
            ];
        }

        $preferredField = $person->getAttribute('preferred_phone_type').'_phone';

        return ['phone' => $phone, $preferredField => $phone];
    }

    public static function fillBlank(Person $person, mixed $value): bool
    {
        $phone = self::normalize($value);

        if ($phone === null || self::has($person, $phone)) {
            return false;
        }

        $preferredType = $person->getAttribute('preferred_phone_type');
        if (in_array($preferredType, ['mobile', 'home'], true)) {
            $preferredField = $preferredType.'_phone';

            if (filled($person->getAttribute($preferredField))) {
                return false;
            }

            $person->setAttribute($preferredField, $phone);
            $person->setAttribute('phone', $phone);

            return true;
        }

        if (filled($person->getAttribute('phone'))) {
            return false;
        }

        $person->setAttribute('phone', $phone);

        return true;
    }

    public static function format(mixed $value): ?string
    {
        return PhoneNumber::format(self::normalize($value));
    }
}
