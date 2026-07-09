<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonDuplicateDecision extends Model
{
    public const DECISION_DISMISSED = 'dismissed';

    protected $fillable = ['group_key', 'person_ids', 'decision', 'notes', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return [
            'person_ids' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
