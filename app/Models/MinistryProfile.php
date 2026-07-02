<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MinistryProfile extends Model
{
    protected $fillable = ['person_id', 'primary_role'];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
