<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class AcademicProfile extends Model
{
    public const INACTIVE_REASONS = [
        'chose_other_college' => 'Chose another college',
        'declined_enrollment' => 'Declined enrollment',
        'created_in_error' => 'Created in error',
        'duplicate' => 'Duplicate record',
        'other' => 'Other',
    ];

    protected $fillable = ['person_id', 'student_status', 'pbc_grad_year', 'major_studied', 'completion_status', 'inactive_at', 'inactive_reason'];

    protected function casts(): array
    {
        return [
            'inactive_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('inactive_at');
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->whereNotNull('inactive_at');
    }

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
