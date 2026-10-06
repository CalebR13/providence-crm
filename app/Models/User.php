<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'first_name', 'last_name', 'email', 'password', 'disabled_at', 'mail_from_name', 'mail_from_address'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->public_uuid ??= (string) Str::uuid();
        });

        static::updating(function (User $user): void {
            if ($user->getOriginal('public_uuid')) {
                $user->public_uuid = $user->getOriginal('public_uuid');
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'disabled_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    public function recruitingProfiles(): HasMany
    {
        return $this->hasMany(RecruitingProfile::class, 'recruiter_id');
    }

    public function campaignAssignments(): HasMany
    {
        return $this->hasMany(CampaignAssignment::class);
    }

    public function scopeAssignableCampaignStaff(Builder $query): Builder
    {
        return $query->whereNull('disabled_at')->where(function (Builder $query): void {
            $query->whereHas('segmentScopes', fn (Builder $scopeQuery) => $scopeQuery->where('key', SegmentScope::CAMPAIGNS))
                ->orWhereHas('roles', fn (Builder $roleQuery) => $roleQuery->where('name', 'system_admin'));
        });
    }

    public function segmentScopes(): BelongsToMany
    {
        return $this->belongsToMany(SegmentScope::class)->withTimestamps();
    }

    public function viewSegmentScopes(): BelongsToMany
    {
        return $this->belongsToMany(SegmentScope::class, 'segment_scope_user_view')->withTimestamps();
    }

    public function scopeAssignableRecruiters(Builder $query): Builder
    {
        return $query
            ->whereNull('disabled_at')
            ->whereHas('roles', fn (Builder $roleQuery) => $roleQuery->where('name', 'recruiter'));
    }

    public function isSystemAdmin(): bool
    {
        return $this->hasRole('system_admin');
    }

    public function segmentScopeKeys(): Collection
    {
        $keys = $this->relationLoaded('segmentScopes')
            ? $this->segmentScopes->pluck('key')
            : $this->segmentScopes()->pluck('key');

        return $keys
            ->map(fn (mixed $scope) => SegmentScope::normalizeKey((string) $scope))
            ->filter()
            ->unique()
            ->values();
    }

    public function accessibleSegmentScopeKeys(): array
    {
        return $this->viewableSegmentScopeKeys();
    }

    public function editableSegmentScopeKeys(): array
    {
        return $this->isSystemAdmin() ? SegmentScope::keys() : $this->segmentScopeKeys()->all();
    }

    public function viewableSegmentScopeKeys(): array
    {
        if ($this->isSystemAdmin()) {
            return SegmentScope::keys();
        }

        $viewKeys = $this->relationLoaded('viewSegmentScopes')
            ? $this->viewSegmentScopes->pluck('key')
            : $this->viewSegmentScopes()->pluck('key');

        return $this->segmentScopeKeys()
            ->merge($viewKeys)
            ->map(fn (mixed $scope) => SegmentScope::normalizeKey((string) $scope))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function hasSegmentScope(string $scope): bool
    {
        $scope = SegmentScope::normalizeKey($scope);

        if (! $scope) {
            return false;
        }

        return $this->segmentScopeKeys()->contains($scope);
    }

    public function canAccessSegment(string $scope): bool
    {
        return $this->canViewSegment($scope);
    }

    public function canAccessAnySegment(array $scopes): bool
    {
        return $this->canViewAnySegment($scopes);
    }

    public function canViewSegment(string $scope): bool
    {
        $scope = SegmentScope::normalizeKey($scope);

        return $scope !== null && in_array($scope, $this->viewableSegmentScopeKeys(), true);
    }

    public function canEditSegment(string $scope): bool
    {
        $scope = SegmentScope::normalizeKey($scope);

        return $scope !== null && in_array($scope, $this->editableSegmentScopeKeys(), true);
    }

    public function canViewAnySegment(array $scopes): bool
    {
        $scopes = SegmentScope::normalizeKeys($scopes);

        return array_intersect($scopes, $this->viewableSegmentScopeKeys()) !== [];
    }

    public function canEditAnySegment(array $scopes): bool
    {
        $scopes = SegmentScope::normalizeKeys($scopes);

        return array_intersect($scopes, $this->editableSegmentScopeKeys()) !== [];
    }

    public function firstAccessibleSegmentScopeKey(): ?string
    {
        $accessibleScopes = $this->accessibleSegmentScopeKeys();

        return collect(SegmentScope::keys())
            ->first(fn (string $scope) => in_array($scope, $accessibleScopes, true));
    }

    public function canAccessPerson(Person $person): bool
    {
        return $this->canViewPerson($person);
    }

    public function canViewPerson(Person $person): bool
    {
        return $this->isSystemAdmin()
            || $person->hasAnySegmentScopeProfile($this->viewableSegmentScopeKeys());
    }

    public function canEditPerson(Person $person): bool
    {
        return $this->isSystemAdmin()
            || $person->hasAnySegmentScopeProfile($this->editableSegmentScopeKeys());
    }

    public function canAccessPersonProfile(Person $person, string $scope): bool
    {
        return $this->canViewPersonProfile($person, $scope);
    }

    public function canViewPersonProfile(Person $person, string $scope): bool
    {
        return $this->canViewSegment($scope)
            && $person->hasSegmentScopeProfile($scope);
    }

    public function canEditPersonProfile(Person $person, string $scope): bool
    {
        return $this->canEditSegment($scope)
            && $person->hasSegmentScopeProfile($scope);
    }

    public function syncSegmentScopes(array $scopes): void
    {
        $this->syncSegmentAccess(
            $this->viewSegmentScopeKeys()->all(),
            $scopes,
        );
    }

    public function viewSegmentScopeKeys(): Collection
    {
        $keys = $this->relationLoaded('viewSegmentScopes')
            ? $this->viewSegmentScopes->pluck('key')
            : $this->viewSegmentScopes()->pluck('key');

        return $keys
            ->map(fn (mixed $scope) => SegmentScope::normalizeKey((string) $scope))
            ->filter()
            ->unique()
            ->values();
    }

    public function syncSegmentAccess(array $viewScopes, array $editScopes): void
    {
        $editKeys = SegmentScope::normalizeKeys($editScopes);
        $viewKeys = array_values(array_diff(SegmentScope::normalizeKeys($viewScopes), $editKeys));
        $scopeIds = SegmentScope::query()
            ->whereIn('key', array_values(array_unique([...$viewKeys, ...$editKeys])))
            ->pluck('id', 'key');

        $this->segmentScopes()->sync(collect($editKeys)->map(fn (string $key) => $scopeIds->get($key))->filter()->all());
        $this->viewSegmentScopes()->sync(collect($viewKeys)->map(fn (string $key) => $scopeIds->get($key))->filter()->all());

        $this->unsetRelation('segmentScopes');
        $this->unsetRelation('viewSegmentScopes');
    }

    public function pendingInvitation(): HasOne
    {
        return $this->hasOne(UserInvitation::class)->whereNull('accepted_at')->latestOfMany();
    }

    public function hasPendingSetup(): bool
    {
        return $this->pendingInvitation !== null;
    }

    public function syncNameFromParts(): void
    {
        $this->name = trim($this->first_name.' '.$this->last_name);
    }

    public function mailFromName(): string
    {
        return $this->mail_from_name ?: config('mail.from.name');
    }

    public function mailFromAddress(): string
    {
        return $this->mail_from_address ?: config('mail.from.address');
    }
}
