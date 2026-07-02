<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    protected $fillable = ['type', 'category', 'title', 'body', 'occurred_at', 'created_by', 'source', 'source_reference', 'score_weight', 'score_category', 'decays', 'decay_floor'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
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
}
