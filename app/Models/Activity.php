<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Activity extends Model
{
    protected $fillable = ['type', 'category', 'title', 'body', 'call_outcome', 'occurred_at', 'follow_up_at', 'created_by', 'source', 'source_reference', 'score_weight', 'score_category', 'decays', 'decay_floor'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'follow_up_at' => 'datetime',
            'decays' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(ActivityTarget::class);
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }
}
