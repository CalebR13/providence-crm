<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OldPathsRegistrationProjection extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'highest_applied_revision' => 'integer',
            'counts' => 'array',
        ];
    }

    public function linkedMembers(): HasMany
    {
        return $this->hasMany(OldPathsRegistrationLinkedMember::class, 'projection_id');
    }
}
