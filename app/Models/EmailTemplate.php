<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A complete, designed HTML email. `source_html` is exactly what was uploaded
 * or pasted; `html` is the sanitized, CSS-inlined version used for sending.
 * Merge tags such as {{ first_name }} are kept as text in both.
 */
#[Fillable(['name', 'subject', 'preheader', 'source_html', 'html', 'created_by', 'updated_by', 'archived_at'])]
class EmailTemplate extends Model
{
    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function broadcasts(): HasMany
    {
        return $this->hasMany(EmailBroadcast::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
