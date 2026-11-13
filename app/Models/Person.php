<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

class Person extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Person $person): void {
            $person->public_uuid ??= (string) Str::uuid();
            $person->profile_revision ??= 1;
        });

        static::updating(function (Person $person): void {
            if ($person->getOriginal('public_uuid')) {
                $person->public_uuid = $person->getOriginal('public_uuid');
            }

            if (! $person->isDirty('profile_revision') && $person->isDirty(['first_name', 'legal_first_name', 'last_name', 'email', 'phone'])) {
                $persistedRevision = (int) static::query()->whereKey($person->getKey())->value('profile_revision');
                $person->profile_revision = max($persistedRevision, (int) ($person->getOriginal('profile_revision') ?? 1)) + 1;
            }
        });

        static::saving(function (Person $person): void {
            // A legal first name is kept only when it differs from the name the person goes by.
            $legal = trim((string) $person->legal_first_name);
            $person->legal_first_name = $legal === '' || mb_strtolower($legal) === mb_strtolower(trim((string) $person->first_name))
                ? null
                : $legal;
            $person->materializePreferredPhone();
        });
    }

    public const PHONE_TYPE_MOBILE = 'mobile';

    public const PHONE_TYPE_HOME = 'home';

    public const PHONE_TYPES = [
        self::PHONE_TYPE_MOBILE,
        self::PHONE_TYPE_HOME,
    ];

    /**
     * Options of the Pipedrive "Unsubscribe" set field. The import stored a
     * person's raw option IDs when more than one option was selected ("63,64").
     */
    private const PIPEDRIVE_UNSUBSCRIBE_OPTIONS = [
        '63' => 'email',
        '64' => 'mail',
    ];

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
        'Onboarding',
        'Student',
        'Alumni',
        'Former Student',
        'Prospect',
    ];

    public const MINISTRY_ROLE_OPTIONS = [
        'associate_pastor' => 'Associate Pastor',
        'associate_pastors_wife' => "Associate Pastor's Wife",
        'director' => 'Director',
        'evangelist' => 'Evangelist',
        'member' => 'Member',
        'missionary' => 'Missionary',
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

    public const COMPLETION_STATUSES = [
        'graduated',
        'walked',
        'withdrew',
        'transferred',
        'dismissed',
    ];

    public const STUDENT_STATUS_LABELS = [
        'application_submitted' => 'Onboarding',
        'current_student' => 'Current Student',
        'alumni' => 'Alumni',
        'former_student' => 'Former Student',
    ];

    public const GENDERS = [
        'male',
        'female',
    ];

    public const INTEREST_LEVELS = [
        'Not Interested',
        'Aware',
        'Engaged',
        'Committed',
        'Applied',
    ];

    public const DEFAULT_INTEREST_LEVEL = 'Aware';

    public const RECRUITING_ENGAGEMENT_STAGES = [
        'Not Interested' => 'not_interested',
        'Aware' => 'aware',
        'Engaged' => 'engaged',
        'Committed' => 'committed',
        'Applied' => 'applied',
    ];

    public const DEFAULT_RECRUITING_ENGAGEMENT_STAGE = 'aware';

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
        'legal_first_name',
        'last_name',
        'email',
        'phone',
        'mobile_phone',
        'home_phone',
        'preferred_phone_type',
        'home_church_id',
        'gender',
        'birthday',
        'address_street',
        'address_city',
        'address_state',
        'address_zip',
        'maiden_name',
        'spouse_name_unlisted',
        'spouse_id',
        'mailing_list',
        'unsubscribe',
        'card_photo_url',
        'submitted_by',
        'nationality',
        'notes',
        'last_contacted_at',
        'last_engagement_at',
        'last_timeline_at',
        'visibility',
        'is_minor',
        'searchable',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'last_contacted_at' => 'datetime',
            'last_engagement_at' => 'datetime',
            'last_timeline_at' => 'datetime',
            'mailing_list' => 'boolean',
            'is_minor' => 'boolean',
            'searchable' => 'boolean',
            'profile_revision' => 'integer',
            'unsubscribe' => 'array',
        ];
    }

    public function setPhoneAttribute(?string $value): void
    {
        $this->attributes['phone'] = PhoneNumber::normalize($value, PhoneNumber::isInternational($value));
    }

    public function setMobilePhoneAttribute(?string $value): void
    {
        $this->attributes['mobile_phone'] = PhoneNumber::normalize($value, PhoneNumber::isInternational($value));
    }

    public function setHomePhoneAttribute(?string $value): void
    {
        $this->attributes['home_phone'] = PhoneNumber::normalize($value, PhoneNumber::isInternational($value));
    }

    public function getFormattedPhoneAttribute(): ?string
    {
        return PhoneNumber::format($this->phone);
    }

    public function getFormattedMobilePhoneAttribute(): ?string
    {
        return PhoneNumber::format($this->mobile_phone);
    }

    public function getFormattedHomePhoneAttribute(): ?string
    {
        return PhoneNumber::format($this->home_phone);
    }

    public function hasTypedPhones(): bool
    {
        return filled($this->mobile_phone) || filled($this->home_phone);
    }

    public function isPhoneUnclassified(): bool
    {
        return filled($this->phone) && ! $this->hasTypedPhones();
    }

    /**
     * Whether the stored unsubscribe flags opt this person out of a channel
     * such as "email" or "sms". Flags are matched case-insensitively and may be
     * stored as a list (["Email"]) or as a map of flag => enabled ({"email": true}).
     */
    public function isUnsubscribedFrom(string $channel): bool
    {
        return in_array(Str::lower(trim($channel)), $this->unsubscribedChannels(), true);
    }

    /**
     * @return list<string>
     */
    public function unsubscribedChannels(): array
    {
        return collect(self::decodeUnsubscribeFlags($this->unsubscribe))
            ->map(function (mixed $value, int|string $key): ?string {
                if (is_string($key)) {
                    $enabled = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? filled($value);

                    return $enabled ? $key : null;
                }

                return is_scalar($value) ? (string) $value : null;
            })
            ->filter()
            ->map(function (string $flag): string {
                // Brackets and quotes survive when staff re-save a double-encoded value as text.
                $flag = Str::lower(trim($flag, " \t\n\r\0\x0B[]\""));

                return self::PIPEDRIVE_UNSUBSCRIBE_OPTIONS[$flag] ?? $flag;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The Pipedrive import JSON-encoded flags before the array cast encoded them
     * again, so stored rows can come back from the cast as a JSON string.
     */
    private static function decodeUnsubscribeFlags(mixed $flags): array
    {
        for ($attempt = 0; is_string($flags) && $attempt < 3; $attempt++) {
            $decoded = json_decode($flags, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return preg_split('/[,\n]+/', $flags) ?: [];
            }

            $flags = $decoded;
        }

        if (is_array($flags)) {
            return $flags;
        }

        return is_scalar($flags) ? [$flags] : [];
    }

    protected function materializePreferredPhone(): void
    {
        $hasMobile = filled($this->mobile_phone);
        $hasHome = filled($this->home_phone);

        if (! $hasMobile && ! $hasHome) {
            $this->attributes['preferred_phone_type'] = null;

            return;
        }

        if ($hasMobile xor $hasHome) {
            $this->attributes['preferred_phone_type'] = $hasMobile
                ? self::PHONE_TYPE_MOBILE
                : self::PHONE_TYPE_HOME;
        } elseif (! in_array($this->preferred_phone_type, self::PHONE_TYPES, true)) {
            $originalPreferredType = $this->getOriginal('preferred_phone_type');

            if (! in_array($originalPreferredType, self::PHONE_TYPES, true)) {
                throw new LogicException('People with both typed phone numbers require a valid preferred phone type.');
            }

            $this->attributes['preferred_phone_type'] = $originalPreferredType;
        }

        $preferredAttribute = $this->preferred_phone_type.'_phone';

        if ($this->isDirty('phone') && filled($this->phone)) {
            $this->{$preferredAttribute} = $this->phone;
        }

        $this->attributes['phone'] = $this->attributes[$preferredAttribute];
    }

    public function scopeSearchNameContact(Builder $query, string $search): Builder
    {
        $search = trim($search);

        if ($search === '') {
            return $query;
        }

        $term = '%'.$search.'%';
        $phoneTerm = PhoneNumber::comparisonKey($search) ?? PhoneNumber::normalizeUs($search);
        $firstName = $this->qualifyColumn('first_name');
        $legalFirstName = $this->qualifyColumn('legal_first_name');
        $lastName = $this->qualifyColumn('last_name');
        $maidenName = $this->qualifyColumn('maiden_name');
        $email = $this->qualifyColumn('email');
        $phone = $this->qualifyColumn('phone');
        $mobilePhone = $this->qualifyColumn('mobile_phone');
        $homePhone = $this->qualifyColumn('home_phone');

        return $query->where(function (Builder $searchQuery) use ($query, $term, $phoneTerm, $firstName, $legalFirstName, $lastName, $maidenName, $email, $phone, $mobilePhone, $homePhone) {
            $searchQuery
                ->where($firstName, 'like', $term)
                ->orWhere($legalFirstName, 'like', $term)
                ->orWhere($lastName, 'like', $term)
                ->orWhere($maidenName, 'like', $term)
                ->orWhereRaw($this->concatForSearch($query, $firstName, ' ', $lastName).' LIKE ?', [$term])
                ->orWhereRaw($this->concatForSearch($query, $legalFirstName, ' ', $lastName).' LIKE ?', [$term])
                ->orWhereRaw($this->concatForSearch($query, $firstName, ' ', $maidenName).' LIKE ?', [$term])
                ->orWhereRaw($this->concatForSearch($query, $maidenName, ', ', $firstName).' LIKE ?', [$term])
                ->orWhere($email, 'like', $term)
                ->orWhere($phone, 'like', $term)
                ->orWhere($mobilePhone, 'like', $term)
                ->orWhere($homePhone, 'like', $term);

            if ($phoneTerm) {
                $normalizedPhoneTerm = '%'.$phoneTerm.'%';
                $searchQuery
                    ->orWhere($phone, 'like', $normalizedPhoneTerm)
                    ->orWhere($mobilePhone, 'like', $normalizedPhoneTerm)
                    ->orWhere($homePhone, 'like', $normalizedPhoneTerm);
            }
        });
    }

    protected function concatForSearch(Builder $query, string $left, string $separator, string $right): string
    {
        $separator = str_replace("'", "''", $separator);

        return $query->getConnection()->getDriverName() === 'sqlite'
            ? "{$left} || '{$separator}' || {$right}"
            : "CONCAT({$left}, '{$separator}', {$right})";
    }

    public function recruitedChurch(): HasOneThrough
    {
        return $this->hasOneThrough(
            Church::class,
            RecruitingProfile::class,
            'person_id',
            'id',
            'id',
            'recruited_church_id'
        );
    }

    public function homeChurch(): BelongsTo
    {
        return $this->belongsTo(Church::class, 'home_church_id');
    }

    public function seniorPastorChurch(): HasOne
    {
        return $this->hasOne(Church::class, 'senior_pastor_id');
    }

    public function spouse(): BelongsTo
    {
        return $this->belongsTo(self::class, 'spouse_id');
    }

    public function personRoles(): HasMany
    {
        return $this->hasMany(PersonRole::class);
    }

    public function recruitingProfile(): HasOne
    {
        return $this->hasOne(RecruitingProfile::class);
    }

    public function activeRecruitingProfile(): HasOne
    {
        return $this->hasOne(RecruitingProfile::class)->active();
    }

    public function scopeActiveRecruiting(Builder $query): Builder
    {
        return $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->active());
    }

    public function scopeVisibleToUser(Builder $query, User $user): Builder
    {
        if ($user->isSystemAdmin()) {
            return $query;
        }

        $scopeKeys = $user->accessibleSegmentScopeKeys();

        if ($scopeKeys === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $scopeQuery) use ($scopeKeys): void {
            if (in_array(SegmentScope::RECRUITING, $scopeKeys, true)) {
                $scopeQuery->orWhereHas('recruitingProfile');
            }

            if (in_array(SegmentScope::ACADEMIC, $scopeKeys, true)) {
                $scopeQuery->orWhereHas('academicProfile');
            }

            if (in_array(SegmentScope::MINISTRY, $scopeKeys, true)) {
                $scopeQuery->orWhereHas('ministryProfile');
            }

            if (in_array(SegmentScope::GUEST_SPEAKERS, $scopeKeys, true)) {
                $scopeQuery->orWhereHas('guestSpeakerProfile');
            }

            if (in_array(SegmentScope::CAMPAIGNS, $scopeKeys, true)) {
                $scopeQuery->orWhereHas('campaignMembers');
            }

            $scopeQuery->orWhere(function (Builder $noProfileQuery): void {
                $noProfileQuery
                    ->whereDoesntHave('recruitingProfile')
                    ->whereDoesntHave('academicProfile')
                    ->whereDoesntHave('ministryProfile')
                    ->whereDoesntHave('guestSpeakerProfile')
                    ->whereDoesntHave('campaignMembers');
            });
        });
    }

    public function academicProfile(): HasOne
    {
        return $this->hasOne(AcademicProfile::class);
    }

    public function activeAcademicProfile(): HasOne
    {
        return $this->hasOne(AcademicProfile::class)->whereNull('inactive_at');
    }

    public function ministryProfile(): HasOne
    {
        return $this->hasOne(MinistryProfile::class);
    }

    public function guestSpeakerProfile(): HasOne
    {
        return $this->hasOne(GuestSpeakerProfile::class);
    }

    public function eventSpeakers(): HasMany
    {
        return $this->hasMany(EventSpeaker::class);
    }

    public function householdMemberships(): HasMany
    {
        return $this->hasMany(HouseholdMember::class);
    }

    public function households(): BelongsToMany
    {
        return $this->belongsToMany(Household::class, 'household_members')
            ->withPivot(['role', 'is_primary_contact', 'joined_at', 'left_at'])
            ->withTimestamps();
    }

    public function relationships(): HasMany
    {
        return $this->hasMany(PersonRelationship::class);
    }

    public function relatedRelationships(): HasMany
    {
        return $this->hasMany(PersonRelationship::class, 'related_person_id');
    }

    public function churchAffiliations(): HasMany
    {
        return $this->hasMany(ChurchAffiliation::class);
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable')
            ->forScope(Tag::SCOPE_PERSON)
            ->withPivot('source')
            ->withTimestamps();
    }

    public function activityTargets(): MorphMany
    {
        return $this->morphMany(ActivityTarget::class, 'target');
    }

    public function eventAttendances(): HasMany
    {
        return $this->hasMany(EventAttendance::class);
    }

    public function eventAttendanceStatusEvents(): HasMany
    {
        return $this->hasMany(EventAttendanceStatusEvent::class);
    }

    public function campaignMembers(): HasMany
    {
        return $this->hasMany(CampaignMember::class);
    }

    public function changeEvents(): HasMany
    {
        return $this->hasMany(PersonChangeEvent::class);
    }

    public function phoneReviews(): HasMany
    {
        return $this->hasMany(PersonPhoneReview::class);
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }

    public function syncFoundationFromLegacy(): void
    {
        $this->syncChurchAffiliationFromLegacy();
        $this->syncSpouseRelationshipFromLegacy();
    }

    public function syncProfileData(array $data, bool $syncChurchAffiliation = true): void
    {
        $existingRecruitingProfile = $this->recruitingProfile()->first();
        $existingAcademicProfile = $this->academicProfile()->first();
        $hasProfileSelection = array_key_exists('profile_selection', $data);
        $profileSelection = $data['profile_selection'] ?? null;
        $hasInterestLevel = array_key_exists('interest_level', $data);
        $hasEngagementStage = array_key_exists('engagement_stage', $data);
        $interestLevel = $hasInterestLevel ? ($data['interest_level'] ?: null) : null;
        $studentStatus = $data['student_status'] ?? $this->studentStatusFromProfileSelection($profileSelection);
        $recruitingMajors = collect($data['majors_of_interest'] ?? [])->filter()->values()->all();
        $shouldHaveAcademicProfile = $hasProfileSelection
            ? in_array($profileSelection, ['application_submitted', 'current_student', 'alumni', 'former_student'], true)
            : (in_array($studentStatus, ['application_submitted', 'current_student', 'alumni', 'former_student'], true)
                || filled($data['pbc_grad_year'] ?? null)
                || filled($data['major_studied'] ?? null)
                || filled($data['completion_status'] ?? null));
        $shouldHaveRecruitingProfile = $hasProfileSelection
            ? $profileSelection === 'recruiting'
            : (filled($interestLevel)
                || filled($data['hs_grad_year'] ?? null)
                || filled($data['origin'] ?? null)
                || filled($data['recruited_church_id'] ?? null)
                || filled($existingRecruitingProfile?->recruited_church_id)
                || $recruitingMajors !== []);

        if ($shouldHaveRecruitingProfile) {
            $recruitingAttributes = [
                'engagement_stage' => match (true) {
                    $hasInterestLevel => self::stageFromInterestLevel($interestLevel),
                    $hasEngagementStage => self::normalizeRecruitingEngagementStage($data['engagement_stage'] ?? null),
                    default => $existingRecruitingProfile?->engagement_stage ?? self::DEFAULT_RECRUITING_ENGAGEMENT_STAGE,
                },
                'hs_grad_year' => $data['hs_grad_year'] ?? null,
                'majors_of_interest' => $recruitingMajors ?: null,
                'origin' => $data['origin'] ?? null,
            ];

            if (array_key_exists('recruited_church_id', $data)) {
                $recruitingAttributes['recruited_church_id'] = $data['recruited_church_id'] ?: null;
            }

            if (array_key_exists('recruiter_id', $data)) {
                $recruitingAttributes['recruiter_id'] = $data['recruiter_id'] ?: null;
            }

            $this->recruitingProfile()->updateOrCreate([], $recruitingAttributes);
        } elseif (! $existingRecruitingProfile?->inactive_at && ! $shouldHaveAcademicProfile) {
            $this->recruitingProfile()->delete();
        }

        if ($shouldHaveAcademicProfile) {
            $this->academicProfile()->updateOrCreate([], [
                'student_status' => $studentStatus,
                'pbc_grad_year' => $data['pbc_grad_year'] ?? null,
                'major_studied' => $data['major_studied'] ?? null,
                'completion_status' => $data['completion_status'] ?? null,
                'inactive_at' => null,
                'inactive_reason' => null,
            ]);

            $this->recruitingProfile()
                ->active()
                ->update([
                    'inactive_at' => now(),
                    'inactive_reason' => 'converted_to_academic',
                ]);
        } elseif (! $existingAcademicProfile?->inactive_at) {
            $this->academicProfile()->update([
                'inactive_at' => now(),
                'inactive_reason' => 'other',
            ]);
        }

        $ministryRole = $data['ministry_role'] ?? null;

        if ($ministryRole && $ministryRole !== 'member') {
            $this->ministryProfile()->updateOrCreate([], [
                'primary_role' => $ministryRole,
            ]);
        } else {
            $this->ministryProfile()->delete();
        }

        $this->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);

        if ($syncChurchAffiliation) {
            $this->syncChurchAffiliationFromLegacy($ministryRole && $ministryRole !== 'member' ? $ministryRole : 'member');
        }
    }

    public function syncRecruitedChurchFromChurchForRecruitingOnly(): void
    {
        $this->load(['recruitingProfile', 'academicProfile', 'ministryProfile']);

        if (! $this->recruitingProfile || $this->recruitingProfile->inactive_at || $this->academicProfile || $this->ministryProfile) {
            return;
        }

        $this->recruitingProfile->update([
            'recruited_church_id' => $this->home_church_id,
        ]);

        $this->setRelation('recruitingProfile', $this->recruitingProfile->refresh());
    }

    public function syncChurchAffiliationFromLegacy(?string $roleOverride = null): void
    {
        if (! $this->home_church_id) {
            $this->churchAffiliations()
                ->where('source', 'legacy_people')
                ->where('is_primary', true)
                ->delete();

            return;
        }

        $role = $roleOverride ?: ($this->effectiveMinistryRole() ?: 'member');

        $this->churchAffiliations()
            ->where('source', 'legacy_people')
            ->where('is_primary', true)
            ->where('church_id', '!=', $this->home_church_id)
            ->delete();

        $this->churchAffiliations()->updateOrCreate([
            'church_id' => $this->home_church_id,
            'source' => 'legacy_people',
            'is_primary' => true,
        ], [
            'role' => $role,
            'title' => self::ministryRoleLabel($role),
            'is_current' => true,
        ]);
    }

    public function syncCurrentChurchAffiliation(?string $mode = null, array $dates = [], ?int $previousChurchId = null, ?string $previousRole = null, ?string $newRoleOverride = null): void
    {
        $this->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);

        $newChurchId = $this->home_church_id ? (int) $this->home_church_id : null;
        $newRole = $newRoleOverride ?: ($this->effectiveMinistryRole() ?: 'member');
        $previousChurchId = $previousChurchId ? (int) $previousChurchId : null;
        $previousRole = $previousRole ?: 'member';
        $changed = $previousChurchId !== $newChurchId || $previousRole !== $newRole;

        if (! $changed) {
            $this->syncChurchAffiliationFromLegacy($newRole);

            return;
        }

        if ($mode !== 'history') {
            $this->applyCurrentChurchCorrection($newChurchId, $newRole);

            return;
        }

        $this->recordCurrentChurchHistory($newChurchId, $newRole, $previousChurchId, $previousRole, $dates);
    }

    public function currentPrimaryAffiliation(): ?ChurchAffiliation
    {
        return $this->currentPrimaryChurchAffiliation();
    }

    public function churchAffiliationHistory()
    {
        $affiliations = $this->relationLoaded('churchAffiliations')
            ? $this->churchAffiliations
            : $this->churchAffiliations()->with('church')->get();

        return $affiliations
            ->sortByDesc(fn (ChurchAffiliation $affiliation) => $affiliation->started_at?->timestamp ?? $affiliation->created_at?->timestamp ?? 0)
            ->values();
    }

    private function applyCurrentChurchCorrection(?int $newChurchId, string $newRole): void
    {
        $this->churchAffiliations()
            ->where('is_primary', true)
            ->delete();

        if (! $newChurchId) {
            return;
        }

        $this->churchAffiliations()->create([
            'church_id' => $newChurchId,
            'role' => $newRole,
            'title' => self::ministryRoleLabel($newRole),
            'is_current' => true,
            'is_primary' => true,
            'source' => 'manual_correction',
        ]);
    }

    private function recordCurrentChurchHistory(?int $newChurchId, string $newRole, ?int $previousChurchId, string $previousRole, array $dates): void
    {
        $startDate = $this->dateFromPrecisionParts($dates['started_at'] ?? []);
        $endDate = ! ($dates['previous_ended_unknown'] ?? false)
            ? $this->dateFromPrecisionParts($dates['previous_ended_at'] ?? [])
            : ['date' => null, 'precision' => null];

        if (! ($dates['previous_ended_unknown'] ?? false) && ! $endDate['date'] && $startDate['date']) {
            $endDate = $startDate;
        }

        $current = $this->currentPrimaryChurchAffiliation();

        if ($current) {
            $current->update([
                'role' => $previousRole,
                'title' => self::ministryRoleLabel($previousRole),
                'ended_at' => $endDate['date'],
                'ended_at_precision' => $endDate['precision'],
                'is_current' => false,
                'is_primary' => false,
                'source' => $current->source ?: 'manual_history',
            ]);
        } elseif ($previousChurchId) {
            $this->churchAffiliations()->create([
                'church_id' => $previousChurchId,
                'role' => $previousRole,
                'title' => self::ministryRoleLabel($previousRole),
                'ended_at' => $endDate['date'],
                'ended_at_precision' => $endDate['precision'],
                'is_current' => false,
                'is_primary' => false,
                'source' => 'manual_history',
            ]);
        }

        $this->churchAffiliations()
            ->where('is_current', true)
            ->where('is_primary', true)
            ->update(['is_current' => false, 'is_primary' => false]);

        if (! $newChurchId) {
            return;
        }

        $this->churchAffiliations()->create([
            'church_id' => $newChurchId,
            'role' => $newRole,
            'title' => self::ministryRoleLabel($newRole),
            'started_at' => $startDate['date'],
            'started_at_precision' => $startDate['precision'],
            'is_current' => true,
            'is_primary' => true,
            'source' => 'manual_history',
        ]);
    }

    private function dateFromPrecisionParts(array $parts): array
    {
        $year = (int) ($parts['year'] ?? 0);

        if ($year <= 0) {
            return ['date' => null, 'precision' => null];
        }

        $month = (int) ($parts['month'] ?? 0);
        $day = (int) ($parts['day'] ?? 0);
        $precision = 'year';

        if ($month < 1 || $month > 12) {
            $month = 1;
            $day = 1;
        } else {
            $precision = 'month';

            if ($day < 1 || $day > Carbon::create($year, $month)->daysInMonth) {
                $day = 1;
            } else {
                $precision = 'day';
            }
        }

        return [
            'date' => Carbon::create($year, $month, $day)->toDateString(),
            'precision' => $precision,
        ];
    }

    public function syncSpouseRelationshipFromLegacy(): void
    {
        $spouseId = $this->spouse_id && $this->spouse_id !== $this->id ? (int) $this->spouse_id : null;

        $this->spouseRelationshipsQuery()
            ->when($spouseId, function (Builder $query) use ($spouseId) {
                $firstId = min($this->id, $spouseId);
                $secondId = max($this->id, $spouseId);

                $query->where(function (Builder $relationshipQuery) use ($firstId, $secondId) {
                    $relationshipQuery
                        ->where('person_id', '!=', $firstId)
                        ->orWhere('related_person_id', '!=', $secondId);
                });
            })
            ->delete();

        if (! $spouseId) {
            return;
        }

        PersonRelationship::updateOrCreate([
            'person_id' => min($this->id, $spouseId),
            'related_person_id' => max($this->id, $spouseId),
            'type' => 'spouse',
        ], [
            'category' => 'family',
        ]);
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

    /**
     * The legal name for official records; the same as full_name unless the legal first name differs.
     */
    public function getLegalFullNameAttribute(): string
    {
        return trim(($this->legal_first_name ?: $this->first_name).' '.$this->last_name);
    }

    public function getAgeAttribute(): ?int
    {
        return $this->birthday?->age;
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
        return $this->recruitingProfile !== null;
    }

    public function hasActiveRecruitingProfile(): bool
    {
        if ($this->relationLoaded('recruitingProfile')) {
            return $this->recruitingProfile !== null && $this->recruitingProfile->inactive_at === null;
        }

        return $this->activeRecruitingProfile()->exists();
    }

    public function hasRecruitingProfile(): bool
    {
        return $this->relationLoaded('recruitingProfile')
            ? $this->recruitingProfile !== null
            : $this->recruitingProfile()->exists();
    }

    public function showsAcademicProfile(): bool
    {
        return $this->academicProfile !== null;
    }

    public function hasActiveAcademicProfile(): bool
    {
        if ($this->relationLoaded('academicProfile')) {
            return $this->academicProfile !== null && $this->academicProfile->inactive_at === null;
        }

        return $this->activeAcademicProfile()->exists();
    }

    public function hasAnySegmentScopeProfile(array $scopes): bool
    {
        $scopes = SegmentScope::normalizeKeys($scopes);

        if ($scopes === []) {
            return false;
        }

        return collect($scopes)->contains(fn (string $scope) => $this->hasSegmentScopeProfile($scope))
            || ! $this->hasAnySegmentProfile();
    }

    public function hasAnySegmentProfile(): bool
    {
        return $this->hasRecruitingProfile()
            || ($this->relationLoaded('academicProfile') ? $this->academicProfile !== null : $this->academicProfile()->exists())
            || $this->showsMinistryProfile()
            || ($this->relationLoaded('guestSpeakerProfile') ? $this->guestSpeakerProfile !== null : $this->guestSpeakerProfile()->exists())
            || ($this->relationLoaded('campaignMembers') ? $this->campaignMembers->isNotEmpty() : $this->campaignMembers()->exists());
    }

    public function hasSegmentScopeProfile(string $scope): bool
    {
        return match (SegmentScope::normalizeKey($scope)) {
            SegmentScope::RECRUITING => $this->hasRecruitingProfile(),
            SegmentScope::ACADEMIC => $this->relationLoaded('academicProfile')
                ? $this->academicProfile !== null
                : $this->academicProfile()->exists(),
            SegmentScope::MINISTRY => $this->showsMinistryProfile(),
            SegmentScope::GUEST_SPEAKERS => $this->relationLoaded('guestSpeakerProfile')
                ? $this->guestSpeakerProfile !== null
                : $this->guestSpeakerProfile()->exists(),
            SegmentScope::CAMPAIGNS => $this->relationLoaded('campaignMembers')
                ? $this->campaignMembers->isNotEmpty()
                : $this->campaignMembers()->exists(),
            default => false,
        };
    }

    public function effectiveRecruitingEngagementStage(): ?string
    {
        if (! $this->recruitingProfile) {
            return null;
        }

        return $this->recruitingProfile->engagement_stage;
    }

    public function effectiveInterestLevel(): ?string
    {
        return self::interestLevelFromStage($this->effectiveRecruitingEngagementStage());
    }

    public function recruitingStageLabel(string $missingLabel = 'No Stage'): ?string
    {
        if (! $this->recruitingProfile) {
            return null;
        }

        return $this->effectiveInterestLevel() ?: $missingLabel;
    }

    public function effectiveHsGradYear(): ?int
    {
        return $this->recruitingProfile?->hs_grad_year;
    }

    public function effectiveOrigin(): ?string
    {
        return $this->recruitingProfile?->origin;
    }

    public function effectiveMajorsOfInterest(): array
    {
        return collect($this->recruitingProfile?->majors_of_interest)
            ->filter()
            ->values()
            ->all();
    }

    public function effectiveRecruitedChurchId(): ?int
    {
        return $this->recruitingProfile?->recruited_church_id;
    }

    public function effectiveRecruiterId(): ?int
    {
        return $this->recruitingProfile?->recruiter_id;
    }

    public function effectiveProfileStatus(): ?string
    {
        if ($this->hasActiveRecruitingProfile()) {
            return 'prospect';
        }

        return $this->effectiveActiveStudentStatus();
    }

    public function effectiveStudentStatus(): ?string
    {
        return $this->academicProfile?->student_status;
    }

    public function effectiveActiveStudentStatus(): ?string
    {
        return $this->hasActiveAcademicProfile() ? $this->effectiveStudentStatus() : null;
    }

    public static function studentStatusLabel(?string $status, string $missingLabel = 'N/A'): string
    {
        if (! $status) {
            return $missingLabel;
        }

        return self::STUDENT_STATUS_LABELS[$status] ?? str($status)->replace('_', ' ')->title()->toString();
    }

    public function effectivePbcGradYear(): ?int
    {
        return $this->academicProfile?->pbc_grad_year;
    }

    public function effectiveMajorStudied(): ?string
    {
        return $this->academicProfile?->major_studied;
    }

    public function effectiveCompletionStatus(): ?string
    {
        return $this->academicProfile?->completion_status;
    }

    public function hasRecruitingHistory(): bool
    {
        return (bool) ($this->effectiveInterestLevel()
            || $this->effectiveOrigin()
            || $this->effectiveHsGradYear()
            || collect($this->effectiveMajorsOfInterest())->filter()->isNotEmpty());
    }

    public function showsMinistryProfile(): bool
    {
        if ($this->relationLoaded('ministryProfile')) {
            return filled($this->ministryProfile?->primary_role) && $this->ministryProfile->primary_role !== 'member';
        }

        return $this->ministryProfile()
            ->whereNotNull('primary_role')
            ->where('primary_role', '!=', 'member')
            ->exists();
    }

    public function profileSummaries(?User $user = null): array
    {
        $summaries = [];
        $ministryRoleLabel = $this->ministry_role_label;

        if (($user === null || $user->canAccessPersonProfile($this, SegmentScope::MINISTRY)) && $ministryRoleLabel) {
            $summaries[] = [
                'label' => 'Ministry',
                'detail' => $ministryRoleLabel,
                'tone' => 'ministry',
            ];
        }

        if (($user === null || $user->canAccessPersonProfile($this, SegmentScope::ACADEMIC)) && $this->hasActiveAcademicProfile()) {
            $detail = $this->academicSummaryDetail();

            if ($this->effectivePbcGradYear() && ! str_contains((string) $detail, (string) $this->effectivePbcGradYear())) {
                $detail = collect([$detail, 'PBC '.$this->effectivePbcGradYear()])->filter()->join(' / ');
            }

            $summaries[] = [
                'label' => 'Academic',
                'detail' => $detail,
                'tone' => 'academic',
            ];
        }

        if (($user === null || $user->canAccessPersonProfile($this, SegmentScope::RECRUITING)) && $this->hasActiveRecruitingProfile()) {
            $detail = $this->recruitingStageLabel();

            if ($this->effectiveHsGradYear()) {
                $detail = collect([$detail, "'".substr((string) $this->effectiveHsGradYear(), -2).' Grad'])->filter()->join(' / ');
            }

            $summaries[] = [
                'label' => 'Recruiting',
                'detail' => $detail,
                'tone' => 'recruiting',
            ];
        }

        if (($user === null || $user->canAccessPersonProfile($this, SegmentScope::GUEST_SPEAKERS)) && $this->guestSpeakerProfile) {
            $usedSpeakerCount = $this->usedSpeakerEventCount();

            $summaries[] = [
                'label' => 'Guest Speaker',
                'detail' => $usedSpeakerCount > 0 ? $usedSpeakerCount.' '.str('event')->plural($usedSpeakerCount)->toString() : null,
                'tone' => 'speaker',
            ];
        }

        return $summaries;
    }

    public function getMinistryRoleLabelAttribute(): ?string
    {
        $role = $this->effectiveMinistryRole();

        if ($role === 'member') {
            return null;
        }

        return $role ? self::ministryRoleLabel($role) : null;
    }

    public function effectiveMinistryRole(): ?string
    {
        return $this->ministryProfile?->primary_role;
    }

    protected function academicSummaryDetail(): ?string
    {
        if ($this->effectiveActiveStudentStatus() === 'application_submitted') {
            return 'Onboarding';
        }

        if ($this->effectiveActiveStudentStatus() === 'current_student') {
            return 'Enrolled';
        }

        if ($this->effectiveActiveStudentStatus() === 'alumni' && $this->effectiveCompletionStatus() === 'graduated' && $this->effectivePbcGradYear()) {
            return $this->effectivePbcGradYear().' Grad';
        }

        return $this->effectiveActiveStudentStatus()
            ? self::studentStatusLabel($this->effectiveActiveStudentStatus())
            : null;
    }

    protected function usedSpeakerEventCount(): int
    {
        $usedStatuses = ['confirmed', 'pending'];

        if (array_key_exists('used_speaker_event_count', $this->getAttributes())) {
            return (int) $this->getAttribute('used_speaker_event_count');
        }

        if ($this->relationLoaded('eventSpeakers')) {
            return $this->eventSpeakers
                ->whereIn('status', $usedStatuses)
                ->count();
        }

        return $this->eventSpeakers()
            ->whereIn('status', $usedStatuses)
            ->count();
    }

    public function derivedRoles(): array
    {
        $roles = [];

        if ($this->hasActiveRecruitingProfile()) {
            $roles[] = 'Prospect';
        }

        $roles[] = match ($this->effectiveActiveStudentStatus()) {
            'application_submitted' => 'Onboarding',
            'current_student' => 'Student',
            'alumni' => 'Alumni',
            'former_student' => 'Former Student',
            default => null,
        };

        $ministryRole = $this->ministryProfile?->primary_role;

        if ($ministryRole && $ministryRole !== 'member') {
            $roles[] = self::ministryRoleLabel($ministryRole);
        }

        return collect($roles)->filter()->unique()->values()->all();
    }

    public static function stageFromInterestLevel(?string $interestLevel): ?string
    {
        $interestLevel = self::normalizeInterestLevel($interestLevel);

        return $interestLevel ? self::RECRUITING_ENGAGEMENT_STAGES[$interestLevel] : null;
    }

    public static function interestLevelFromStage(?string $stage): ?string
    {
        $stage = self::normalizeRecruitingEngagementStage($stage);

        return $stage ? array_flip(self::RECRUITING_ENGAGEMENT_STAGES)[$stage] : null;
    }

    public static function normalizeInterestLevel(?string $interestLevel): ?string
    {
        $interestLevel = trim((string) $interestLevel);

        if ($interestLevel === 'Declined') {
            return 'Not Interested';
        }

        return in_array($interestLevel, self::INTEREST_LEVELS, true) ? $interestLevel : null;
    }

    public static function normalizeRecruitingEngagementStage(?string $stage): ?string
    {
        $stage = trim((string) $stage);

        if ($stage === 'declined') {
            return 'not_interested';
        }

        return in_array($stage, array_values(self::RECRUITING_ENGAGEMENT_STAGES), true) ? $stage : null;
    }

    public static function ministryRoleLabel(string $role): string
    {
        return self::MINISTRY_ROLE_OPTIONS[$role] ?? str($role)->replace('_', ' ')->title()->toString();
    }

    protected function studentStatusFromProfileSelection(?string $profileSelection): ?string
    {
        return match ($profileSelection) {
            'application_submitted' => 'application_submitted',
            'current_student' => 'current_student',
            'alumni' => 'alumni',
            'former_student' => 'former_student',
            default => null,
        };
    }

    protected function spouseRelationshipsQuery(): Builder
    {
        return PersonRelationship::query()
            ->where('type', 'spouse')
            ->where(function (Builder $query) {
                $query->where('person_id', $this->id)
                    ->orWhere('related_person_id', $this->id);
            });
    }

    protected function currentPrimaryChurchAffiliation(): ?ChurchAffiliation
    {
        if ($this->relationLoaded('churchAffiliations')) {
            return $this->churchAffiliations
                ->where('is_current', true)
                ->where('is_primary', true)
                ->first();
        }

        return $this->churchAffiliations()
            ->where('is_current', true)
            ->where('is_primary', true)
            ->first();
    }
}
