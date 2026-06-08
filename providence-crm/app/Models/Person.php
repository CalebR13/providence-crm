<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Person extends Model
{
    use HasFactory;

    public const ROLES = [
        'Pastor',
        'Associate Pastor',
        'Youth Director',
        'Principal',
        'Evangelist',
        'Missionary',
        "Pastor's Wife",
        "Associate Pastor's Wife",
        "Evangelist's Wife",
        "Missionary's Wife",
        "Youth Director's Wife",
        'Circuit Judge',
        'Director',
        'Member',
        'Owner',
        'Pastor Emeritus',
        'President',
        'President Emeritus',
        'Secretary',
        'Spanish Pastor',
        'Teacher',
        'Staff',
        'Student',
        'Alumni',
        'Former Student',
        'Prospect',
    ];

    public const MINISTRY_ROLE_OPTIONS = [
        'associate_pastor' => 'Associate Pastor',
        'associate_pastors_wife' => "Associate Pastor's Wife",
        'circuit_judge' => 'Circuit Judge',
        'director' => 'Director',
        'evangelist' => 'Evangelist',
        'member' => 'Member',
        'missionary' => 'Missionary',
        'owner' => 'Owner',
        'pastor' => 'Pastor',
        'pastor_emeritus' => 'Pastor Emeritus',
        'pastors_wife' => "Pastor's Wife",
        'president' => 'President',
        'president_emeritus' => 'President Emeritus',
        'principal' => 'Principal',
        'secretary' => 'Secretary',
        'spanish_pastor' => 'Spanish Pastor',
        'youth_director' => 'Youth Director',
        'youth_directors_wife' => "Youth Director's Wife",
        'teacher' => 'Teacher',
        'missionarys_wife' => "Missionary's Wife",
        'evangelists_wife' => "Evangelist's Wife",
        'staff' => 'Staff',
    ];

    public const RELATIONSHIP_STATUSES = [
        'prospect',
        'applicant',
        'current_student',
        'alumni',
        'former_student',
        'did_not_attend',
        'never_attended',
    ];

    public const COMPLETION_STATUSES = [
        'graduated',
        'walked',
        'withdrew',
        'transferred',
        'dismissed',
    ];

    public const GENDERS = [
        'male',
        'female',
    ];

    public const INTEREST_LEVELS = [
        'Aware',
        'Engaged',
        'Committed',
        'Not Interested',
        'Declined',
    ];

    public const ORIGINS = [
        'mens_tour',
        'ladies_tour',
        'youth_conference',
        'kyte_river',
        'other_nw_events',
        'website',
        'phone_inquiry',
        'email_inquiry',
        'referral',
        'other',
    ];

    public const MAJORS_OF_INTEREST = [
        'Pastoral Theology',
        'Pastoral Assistant',
        'Missions',
        'Evangelism',
        'Church Music Education',
        'Elementary Education',
        'Secondary Education',
        'Graphic Design',
        'Secretarial',
        'General Studies',
        'One Year Bible Certificate',
    ];

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'home_church_id',
        'current_church_id',
        'primary_ministry_church_id',
        'gender',
        'birthday',
        'address_street',
        'address_city',
        'address_state',
        'address_zip',
        'maiden_name',
        'spouse_name_unlisted',
        'spouse_id',
        'hs_grad_year',
        'pbc_grad_year',
        'major_studied',
        'relationship_status',
        'completion_status',
        'origin',
        'mailing_list',
        'unsubscribe',
        'majors_of_interest',
        'card_photo_url',
        'submitted_by',
        'pipedrive_id',
        'nationality',
        'notes',
        'has_providence_profile',
        'has_ministry_profile',
        'ministry_role',
        'interest_level',
        'last_activity_date',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'last_activity_date' => 'date',
            'mailing_list' => 'boolean',
            'has_providence_profile' => 'boolean',
            'has_ministry_profile' => 'boolean',
            'unsubscribe' => 'array',
            'majors_of_interest' => 'array',
        ];
    }

    public function homeChurch(): BelongsTo
    {
        return $this->belongsTo(Church::class, 'home_church_id');
    }

    public function currentChurch(): BelongsTo
    {
        return $this->belongsTo(Church::class, 'current_church_id');
    }

    public function primaryMinistryChurch(): BelongsTo
    {
        return $this->belongsTo(Church::class, 'primary_ministry_church_id');
    }

    public function spouse(): BelongsTo
    {
        return $this->belongsTo(self::class, 'spouse_id');
    }

    public function personRoles(): HasMany
    {
        return $this->hasMany(PersonRole::class);
    }

    public function syncRoles(array $roles): void
    {
        $normalizedRoles = collect($roles)
            ->filter()
            ->map(fn (mixed $role) => trim((string) $role))
            ->intersect(self::ROLES)
            ->unique()
            ->values();

        $this->personRoles()->delete();

        if ($normalizedRoles->isEmpty()) {
            return;
        }

        $timestamp = now();

        $this->personRoles()->createMany(
            $normalizedRoles->map(fn (string $role) => [
                'role' => $role,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])->all()
        );
    }

    protected function roles(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->relationLoaded('personRoles')
                ? $this->personRoles->pluck('role')->all()
                : $this->personRoles()->pluck('role')->all(),
        );
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    public function hasAnyRole(array $roles): bool
    {
        return collect($this->roles)->intersect($roles)->isNotEmpty();
    }

    public function showsRecruitingProfile(): bool
    {
        return $this->has_providence_profile && in_array($this->relationship_status, ['prospect', 'applicant', 'did_not_attend'], true);
    }

    public function showsProvidenceAttendeeProfile(): bool
    {
        return $this->has_providence_profile && in_array($this->relationship_status, ['current_student', 'alumni', 'former_student'], true);
    }

    public function hasProvidenceRecruitingHistory(): bool
    {
        return (bool) ($this->interest_level
            || $this->origin
            || $this->hs_grad_year
            || collect($this->majors_of_interest)->filter()->isNotEmpty());
    }

    public function showsMinistryProfile(): bool
    {
        return (bool) ($this->ministry_role || $this->spouse_id || $this->spouse_name_unlisted);
    }

    public function getMinistryRoleLabelAttribute(): ?string
    {
        return $this->ministry_role ? (self::MINISTRY_ROLE_OPTIONS[$this->ministry_role] ?? str($this->ministry_role)->replace('_', ' ')->title()->toString()) : null;
    }

    public function derivedRoles(): array
    {
        $roles = [];

        if ($this->has_providence_profile) {
            $roles[] = match ($this->relationship_status) {
                'prospect', 'applicant', 'did_not_attend' => 'Prospect',
                'current_student' => 'Student',
                'alumni' => 'Alumni',
                'former_student' => 'Former Student',
                default => null,
            };
        }

        if ($this->ministry_role) {
            $roles[] = self::MINISTRY_ROLE_OPTIONS[$this->ministry_role] ?? null;
        }

        return collect($roles)->filter()->unique()->values()->all();
    }
}
