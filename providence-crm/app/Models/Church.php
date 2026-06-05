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
        'denomination',
        'city',
        'state',
        'phone',
        'email',
        'website',
        'nationality',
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

    public function people(): HasMany
    {
        return $this->hasMany(Person::class);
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
