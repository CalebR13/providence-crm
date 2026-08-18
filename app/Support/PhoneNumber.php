<?php

namespace App\Support;

class PhoneNumber
{
    public static function normalize(?string $value, bool $international = false): ?string
    {
        if (blank($value)) {
            return null;
        }

        return $international
            ? self::normalizeInternational($value)
            : self::normalizeUs($value);
    }

    public static function normalizeUs(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value);

        return $digits === '' ? null : $digits;
    }

    public static function normalizeInternational(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $value = trim($value);
        $digits = preg_replace('/\D/', '', $value);

        if ($digits === '') {
            return null;
        }

        return '+'.$digits;
    }

    public static function normalizeForStorage(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $value = trim($value);
        $digits = preg_replace('/\D/', '', $value);

        if ($digits === '') {
            return null;
        }

        if (self::hasExtension($value)) {
            return $value;
        }

        $length = strlen($digits);

        if ($length === 10) {
            return $digits;
        }

        if ($length === 11 && str_starts_with($digits, '1')) {
            return substr($digits, 1);
        }

        if ($length >= 11 && $length <= 15) {
            return '+'.$digits;
        }

        return $value;
    }

    public static function comparisonKey(?string $value): ?string
    {
        if (blank($value) || self::hasExtension($value)) {
            return null;
        }

        $value = trim($value);
        $digits = preg_replace('/\D/', '', $value);

        if (strlen($digits) === 10) {
            return $digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return substr($digits, 1);
        }

        if (str_starts_with($value, '+') && strlen($digits) >= 7 && strlen($digits) <= 15) {
            return '+'.$digits;
        }

        return null;
    }

    public static function format(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if (str_starts_with(trim($value), '+')) {
            return trim($value);
        }

        $digits = self::normalizeUs($value);

        if ($digits === null) {
            return null;
        }

        if (strlen($digits) !== 10) {
            return $value;
        }

        return substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6);
    }

    public static function isValidUsNumber(?string $value): bool
    {
        $digits = self::normalizeUs($value);

        return $digits === null || strlen($digits) === 10;
    }

    public static function isValidInternationalNumber(?string $value): bool
    {
        $normalized = self::normalizeInternational($value);

        if ($normalized === null) {
            return true;
        }

        $digits = preg_replace('/\D/', '', $normalized);

        return strlen($digits) >= 7 && strlen($digits) <= 15;
    }

    public static function isInternational(?string $value): bool
    {
        return filled($value) && str_starts_with(trim($value), '+');
    }

    protected static function hasExtension(string $value): bool
    {
        return (bool) preg_match('/(?:ext\.?|extension|\bx)\s*\d+\s*$/i', $value);
    }
}
