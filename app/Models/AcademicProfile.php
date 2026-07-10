<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class AcademicProfile extends Model
{
    protected $fillable = ['person_id', 'student_status', 'pbc_grad_year', 'major_studied', 'completion_status'];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable')
            ->forScope(Tag::SCOPE_ACADEMIC)
            ->withPivot('source')
            ->withTimestamps();
    }
}
