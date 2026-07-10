<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class MinistryProfile extends Model
{
    protected $fillable = ['person_id', 'primary_role'];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable')
            ->forScope(Tag::SCOPE_MINISTRY)
            ->withPivot('source')
            ->withTimestamps();
    }
}
