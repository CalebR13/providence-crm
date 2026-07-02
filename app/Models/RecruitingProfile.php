<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecruitingProfile extends Model
{
    protected $fillable = ['person_id', 'profile_status', 'engagement_stage', 'hs_grad_year', 'majors_of_interest', 'origin', 'recruited_church_id'];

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
}
