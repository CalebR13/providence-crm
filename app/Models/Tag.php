<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class Tag extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const SCOPE_PERSON = 'person';

    public const SCOPE_RECRUITING = 'recruiting';

    public const SCOPE_MINISTRY = 'ministry';

    public const SCOPE_ACADEMIC = 'academic';

    public const SCOPE_GUEST_SPEAKER = 'guest_speaker';

    protected $fillable = ['name', 'description', 'slug', 'type', 'status'];

    protected static function booted(): void
    {
        static::saving(function (Tag $tag): void {
            $tag->type = self::normalizeScope($tag->type);
        });
    }

    public static function statuses(): array
    {
        return [self::STATUS_ACTIVE, self::STATUS_INACTIVE];
    }

    public static function scopes(): array
    {
        return [
            self::SCOPE_PERSON,
            self::SCOPE_RECRUITING,
            self::SCOPE_MINISTRY,
            self::SCOPE_ACADEMIC,
            self::SCOPE_GUEST_SPEAKER,
        ];
    }

    public static function scopeLabels(): array
    {
        return [
            self::SCOPE_PERSON => 'Person',
            self::SCOPE_RECRUITING => 'Recruiting',
            self::SCOPE_MINISTRY => 'Ministry',
            self::SCOPE_ACADEMIC => 'Academic',
            self::SCOPE_GUEST_SPEAKER => 'Guest Speaker',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeForScope(Builder $query, string $scope): Builder
    {
        $scope = self::normalizeScope($scope);

        if ($scope === self::SCOPE_PERSON) {
            return $query->where(function (Builder $query): void {
                $query->where('type', self::SCOPE_PERSON)
                    ->orWhereNull('type')
                    ->orWhere('type', '');
            });
        }

        return $query->where('type', $scope);
    }

    public function scopePersonScope(Builder $query): Builder
    {
        return $query->forScope(self::SCOPE_PERSON);
    }

    public static function normalizeScope(?string $scope): string
    {
        $scope = filled($scope) ? trim($scope) : self::SCOPE_PERSON;

        return in_array($scope, self::scopes(), true) ? $scope : self::SCOPE_PERSON;
    }

    public function normalizedScope(): string
    {
        return self::normalizeScope($this->type);
    }

    public function scopeLabel(): string
    {
        return self::scopeLabels()[$this->normalizedScope()] ?? str($this->normalizedScope())->headline()->toString();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function people(): MorphToMany
    {
        return $this->morphedByMany(Person::class, 'taggable')->withPivot('source')->withTimestamps();
    }

    public function recruitingProfiles(): MorphToMany
    {
        return $this->morphedByMany(RecruitingProfile::class, 'taggable')->withPivot('source')->withTimestamps();
    }

    public function ministryProfiles(): MorphToMany
    {
        return $this->morphedByMany(MinistryProfile::class, 'taggable')->withPivot('source')->withTimestamps();
    }

    public function academicProfiles(): MorphToMany
    {
        return $this->morphedByMany(AcademicProfile::class, 'taggable')->withPivot('source')->withTimestamps();
    }

    public function guestSpeakerProfiles(): MorphToMany
    {
        return $this->morphedByMany(GuestSpeakerProfile::class, 'taggable')->withPivot('source')->withTimestamps();
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }
}
