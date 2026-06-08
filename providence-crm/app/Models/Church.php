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
        'city',
        'state',
        'phone',
        'email',
        'website',
        'christian_school',
        'po_box',
        'pipedrive_id',
        'latest_soul_winning_rating',
        'latest_recommend_returning',
        'total_visits',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'latest_soul_winning_rating' => 'integer',
            'latest_recommend_returning' => 'integer',
            'total_visits' => 'integer',
        ];
    }

    public function homePeople(): HasMany
    {
        return $this->hasMany(Person::class, 'home_church_id');
    }

    public function currentPeople(): HasMany
    {
        return $this->hasMany(Person::class, 'current_church_id');
    }

    public function ministryPeople(): HasMany
    {
        return $this->hasMany(Person::class, 'primary_ministry_church_id');
    }

    public function recruitingActivities(): HasMany
    {
        return $this->hasMany(RecruitingActivity::class);
    }

    public function churchVisits(): HasMany
    {
        return $this->hasMany(ChurchVisit::class);
    }
}
