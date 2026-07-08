<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class RecruitingProfile extends Model
{
    protected $fillable = ['person_id', 'profile_status', 'engagement_stage', 'hs_grad_year', 'majors_of_interest', 'origin', 'recruited_church_id', 'recruiter_id'];

    protected function casts(): array
    {
        return [
            'majors_of_interest' => 'array',
        ];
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
