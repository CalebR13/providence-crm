<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
}
