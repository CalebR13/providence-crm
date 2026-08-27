<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ActivityType extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const CATEGORIES = ['communication', 'visit', 'outreach', 'activity', 'recruiting'];

    protected $fillable = ['name', 'slug', 'description', 'category', 'status'];

    public static function statuses(): array
    {
        return [self::STATUS_ACTIVE, self::STATUS_INACTIVE];
    }

    public static function options(bool $activeOnly = true): array
    {
        return self::query()
            ->when($activeOnly, fn (Builder $query) => $query->active())
            ->orderBy('name')
            ->pluck('name', 'slug')
            ->all();
    }

    public static function groupedOptions(?string $currentType = null): array
    {
        $activityTypes = self::query()
            ->active()
            ->orderBy('category')
            ->orderBy('name')
            ->get(['slug', 'name', 'category']);

        if ($currentType && ! $activityTypes->contains('slug', $currentType)) {
            if ($currentActivityType = self::query()->where('slug', $currentType)->first(['slug', 'name', 'category'])) {
                $activityTypes->push($currentActivityType);
            }
        }

        return $activityTypes
            ->groupBy('category')
            ->map(fn ($types) => $types->map(fn (ActivityType $type) => [
                'slug' => $type->slug,
                'name' => $type->name,
            ])->values()->all())
            ->all();
    }

    public static function categories(): array
    {
        return self::CATEGORIES;
    }

    public static function defaultTypes(): Collection
    {
        return collect([
            ['slug' => 'campus_visit', 'name' => 'Campus Visit', 'category' => 'visit'],
            ['slug' => 'church_presentation', 'name' => 'Church Presentation', 'category' => 'visit'],
            ['slug' => 'info_session', 'name' => 'Info Session', 'category' => 'visit'],
            ['slug' => 'event', 'name' => 'Event', 'category' => 'visit'],
            ['slug' => 'meeting', 'name' => 'Meeting', 'category' => 'visit'],
            ['slug' => 'pbc_tour', 'name' => 'PBC Tour', 'category' => 'visit'],
            ['slug' => 'tour_stop', 'name' => 'Tour Stop', 'category' => 'visit'],
            ['slug' => 'call', 'name' => 'Call', 'category' => 'communication'],
            ['slug' => 'email', 'name' => 'Email', 'category' => 'communication'],
            ['slug' => 'text_sms', 'name' => 'Text Message', 'category' => 'communication'],
            ['slug' => 'mailing', 'name' => 'Mailing', 'category' => 'outreach'],
            ['slug' => 'pbc_card', 'name' => 'PBC Card', 'category' => 'outreach'],
            ['slug' => 'web_touch', 'name' => 'Web Touch', 'category' => 'outreach'],
            ['slug' => 'activity', 'name' => 'Activity', 'category' => 'activity'],
            ['slug' => 'other', 'name' => 'Other', 'category' => 'activity'],
        ]);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
