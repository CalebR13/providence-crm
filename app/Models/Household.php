<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Household extends Model
{
    protected $fillable = ['name', 'church_id', 'address_street', 'address_city', 'address_state', 'address_zip'];

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(HouseholdMember::class);
    }

    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'household_members')
            ->withPivot(['role', 'is_primary_contact', 'joined_at', 'left_at'])
            ->withTimestamps();
    }

    public function activityTargets(): MorphMany
    {
        return $this->morphMany(ActivityTarget::class, 'target');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }
}
