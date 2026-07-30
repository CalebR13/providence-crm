<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['key', 'label'])]
class SegmentScope extends Model
{
    public const RECRUITING = 'recruiting';

    public const ACADEMIC = 'academic';

    public const MINISTRY = 'ministry';

    public const GUEST_SPEAKERS = 'guest_speakers';

    public const CAMPAIGNS = 'campaigns';

    public const LABELS = [
        self::RECRUITING => 'Recruiting',
        self::ACADEMIC => 'Academic',
        self::MINISTRY => 'Ministry',
        self::GUEST_SPEAKERS => 'Guest Speakers',
        self::CAMPAIGNS => 'Campaigns',
    ];

    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    public static function options(): array
    {
        return self::LABELS;
    }

    public static function normalizeKey(?string $scope): ?string
    {
        return match ($scope) {
            self::RECRUITING => self::RECRUITING,
            self::ACADEMIC => self::ACADEMIC,
            self::MINISTRY => self::MINISTRY,
            self::GUEST_SPEAKERS, 'guest-speakers', 'guest_speaker' => self::GUEST_SPEAKERS,
            self::CAMPAIGNS, 'campaign' => self::CAMPAIGNS,
            default => null,
        };
    }

    public static function normalizeKeys(array $scopes): array
    {
        return collect($scopes)
            ->map(fn (mixed $scope) => self::normalizeKey((string) $scope))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public static function resourceKeyToScope(string $resource): ?string
    {
        return match ($resource) {
            self::RECRUITING => self::RECRUITING,
            self::ACADEMIC => self::ACADEMIC,
            self::MINISTRY => self::MINISTRY,
            'guest-speakers' => self::GUEST_SPEAKERS,
            'campaign-members' => self::CAMPAIGNS,
            default => null,
        };
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
