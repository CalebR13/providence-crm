<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'pipedrive_id',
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

    public function recruitedPeople(): HasMany
    {
        return $this->hasMany(Person::class, 'recruited_church_id');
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
}
