<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphedByMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Tag extends Model
{
    protected $fillable = ['name', 'slug', 'type'];

    public function people(): MorphedByMany
    {
        return $this->morphedByMany(Person::class, 'taggable')->withPivot('source')->withTimestamps();
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }
}
