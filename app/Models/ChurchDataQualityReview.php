<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChurchDataQualityReview extends Model
{
    public const ISSUE_MISSING_SENIOR_PASTOR = 'missing_senior_pastor';

    public const DECISION_NO_CURRENT_PASTOR = 'no_current_pastor';

    public const DECISION_DEFERRED = 'deferred';

    protected $fillable = [
        'church_id',
        'issue_key',
        'decision',
        'notes',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
