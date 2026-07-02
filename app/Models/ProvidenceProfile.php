<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProvidenceProfile extends Model
{
    protected $fillable = ['person_id', 'status'];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
