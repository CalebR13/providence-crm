<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonPhoneReview extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_REVIEWED = 'reviewed';

    public const STATUS_STALE = 'stale';

    public const DECISIONS = ['mobile', 'home', 'church_only', 'shared', 'deferred'];

    protected $fillable = [
        'person_id',
        'person_snapshot',
        'selected_church_id',
        'phone_snapshot',
        'evidence',
        'has_exact_church_match',
        'evidence_hash',
        'status',
        'decision',
        'classified_phone_type',
        'notes',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'person_snapshot' => 'array',
            'has_exact_church_match' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function selectedChurch(): BelongsTo
    {
        return $this->belongsTo(Church::class, 'selected_church_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
