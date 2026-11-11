<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    public const SCHOOL_YEAR_STARTS_ON = 'school_year_starts_on';

    public const EVENTS_NWBBC_BLOCKED_EMAILS = 'events_nwbbc_blocked_emails';

    public const BROADCAST_POSTAL_ADDRESS = 'broadcast_postal_address';

    public const DEFAULT_EVENTS_NWBBC_BLOCKED_EMAILS = [
        'n/a',
        'na',
        'none',
        'no email',
        'noemail',
        'unknown',
        'unknown@example.com',
        'noemail@example.com',
        'test@test.com',
    ];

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

    public static function eventsNwbbcBlockedEmails(): array
    {
        $value = self::get(self::EVENTS_NWBBC_BLOCKED_EMAILS);

        if ($value === null) {
            return self::DEFAULT_EVENTS_NWBBC_BLOCKED_EMAILS;
        }

        return self::parseEventsNwbbcBlockedEmails($value);
    }

    /**
     * The physical mailing address required in the footer of every broadcast.
     */
    public static function broadcastPostalAddress(): ?string
    {
        $value = trim((string) self::get(self::BROADCAST_POSTAL_ADDRESS, ''));

        return $value !== '' ? $value : null;
    }

    public static function eventsNwbbcBlockedEmailsText(): string
    {
        return implode("\n", self::eventsNwbbcBlockedEmails());
    }

    public static function normalizeEventsNwbbcBlockedEmailsText(?string $value): string
    {
        return implode("\n", self::parseEventsNwbbcBlockedEmails((string) $value));
    }

    private static function parseEventsNwbbcBlockedEmails(string $value): array
    {
        return collect(preg_split('/[\r\n,]+/', strtolower($value)) ?: [])
            ->map(fn (string $email) => trim($email))
            ->filter(fn (string $email) => $email !== '')
            ->unique()
            ->values()
            ->all();
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
