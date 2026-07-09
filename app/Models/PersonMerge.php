<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonMerge extends Model
{
    protected $fillable = [
        'survivor_person_id',
        'duplicate_person_id',
        'merged_by',
        'merged_at',
        'field_decisions',
        'survivor_snapshot',
        'duplicate_snapshot',
        'related_summary',
    ];

    protected function casts(): array
    {
        return [
            'merged_at' => 'datetime',
            'field_decisions' => 'array',
            'survivor_snapshot' => 'array',
            'duplicate_snapshot' => 'array',
            'related_summary' => 'array',
        ];
    }

    public function survivor(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'survivor_person_id');
    }

    public function merger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by');
    }
}
