<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HouseholdMember extends Model
{
    protected $fillable = ['household_id', 'person_id', 'role', 'is_primary_contact', 'joined_at', 'left_at'];

    protected function casts(): array
    {
        return [
            'is_primary_contact' => 'boolean',
            'joined_at' => 'date',
            'left_at' => 'date',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
