<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Church extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'pastor',
        'address_street',
        'address_city',
        'address_state',
        'address_zip',
        'phone',
        'email',
        'website',
        'has_christian_school',
    ];

    protected function casts(): array
    {
        return [
            'has_christian_school' => 'boolean',
        ];
    }

    public function setPhoneAttribute(?string $value): void
    {
        $this->attributes['phone'] = PhoneNumber::normalize($value, PhoneNumber::isInternational($value));
    }

    public function getFormattedPhoneAttribute(): ?string
    {
        return PhoneNumber::format($this->phone);
    }

    public function homePeople(): HasMany
    {
        return $this->hasMany(Person::class, 'home_church_id');
    }

    public function recruitedPeople(): HasManyThrough
    {
        return $this->hasManyThrough(
            Person::class,
            RecruitingProfile::class,
            'recruited_church_id',
            'id',
            'id',
            'person_id'
        );
    }

    public function recruitingActivities(): HasMany
    {
        return $this->hasMany(RecruitingActivity::class);
    }

    public function affiliations(): HasMany
    {
        return $this->hasMany(ChurchAffiliation::class);
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }

    public function activityTargets(): MorphMany
    {
        return $this->morphMany(ActivityTarget::class, 'target');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }

    public function eventAttendances(): HasMany
    {
        return $this->hasMany(EventAttendance::class);
    }

    protected function displayName(): Attribute
    {
        return Attribute::make(
            get: function () {
                $location = collect([$this->address_city, $this->address_state])->filter()->join(', ');

                return $location ? "{$this->name} ({$location})" : $this->name;
            },
        );
    }

    protected function shortenedName(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->withLocation($this->shortenChurchName($this->name)),
        );
    }

    protected function abbreviation(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->withLocation($this->churchInitials($this->name)),
        );
    }

    protected function withLocation(?string $name): ?string
    {
        $location = collect([$this->address_city, $this->address_state])->filter()->join(', ');

        return $location ? "{$name} ({$location})" : $name;
    }

    protected function shortenChurchName(?string $name): ?string
    {
        if (! $name) {
            return $name;
        }

        return preg_replace([
            '/\bBaptist Church$/i',
            '/\bBaptist Temple$/i',
            '/\bBaptist Tabernacle$/i',
        ], [
            'BC',
            'BT',
            'BT',
        ], $name);
    }

    protected function churchInitials(?string $name): ?string
    {
        if (! $name) {
            return $name;
        }

        preg_match_all('/\b[A-Za-z]/', $name, $matches);

        return strtoupper(implode('', $matches[0]));
    }
}
