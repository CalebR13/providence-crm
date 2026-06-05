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
        'notes',
    ];

    public function people(): HasMany
    {
        return $this->hasMany(Person::class);
    }

    public function recruitingActivities(): HasMany
    {
        return $this->hasMany(RecruitingActivity::class);
    }
}
