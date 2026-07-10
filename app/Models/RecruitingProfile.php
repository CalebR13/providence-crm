<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;

class RecruitingProfile extends Model
{
    public const DELETE_PROFILE_REASON = 'delete_recruiting_profile';

    public const INACTIVE_REASONS = [
        'aged_out' => 'Aged out',
        'converted_to_academic' => 'Moved to Academic',
        'not_pursuing' => 'Not pursuing anymore',
        'no_response' => 'No response',
        'duplicate' => 'Duplicate record',
        self::DELETE_PROFILE_REASON => 'Delete recruiting profile',
        'other' => 'Other',
    ];

    protected $fillable = ['person_id', 'engagement_stage', 'hs_grad_year', 'majors_of_interest', 'origin', 'recruited_church_id', 'recruiter_id', 'inactive_at', 'inactive_reason'];

    protected static function booted(): void
    {
        static::saving(function (RecruitingProfile $profile): void {
            if (! array_key_exists('engagement_stage', $profile->getAttributes())) {
                $profile->engagement_stage = Person::DEFAULT_RECRUITING_ENGAGEMENT_STAGE;

                return;
            }

            $profile->engagement_stage = Person::normalizeRecruitingEngagementStage($profile->engagement_stage);
        });
    }

    protected function casts(): array
    {
        return [
            'majors_of_interest' => 'array',
            'inactive_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('inactive_at');
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->whereNotNull('inactive_at');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function recruitedChurch(): BelongsTo
    {
        return $this->belongsTo(Church::class, 'recruited_church_id');
    }

    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recruiter_id');
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable')
            ->forScope(Tag::SCOPE_RECRUITING)
            ->withPivot('source')
            ->withTimestamps();
    }

    protected function grade(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->displayGrade(),
        );
    }

    public function displayGrade(?Carbon $today = null): ?string
    {
        if (! $this->hs_grad_year) {
            return null;
        }

        $today ??= now();
        [$startMonth, $startDay] = array_map('intval', explode('-', AppSetting::schoolYearStartsOn()));
        $schoolYearEnd = $today->copy()->month($startMonth)->day($startDay)->startOfDay()->lte($today)
            ? $today->year + 1
            : $today->year;
        $grade = 12 - ((int) $this->hs_grad_year - $schoolYearEnd);

        if ($grade < 1 || $grade > 12) {
            return null;
        }

        return $grade.$this->ordinalSuffix($grade);
    }

    private function ordinalSuffix(int $number): string
    {
        if (in_array($number % 100, [11, 12, 13], true)) {
            return 'th';
        }

        return match ($number % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };
    }
}
