<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class OldPathsProfileCorrectionProposal extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(function (self $proposal): void {
            $allowed = ['status', 'reviewed_at', 'updated_at'];
            if (array_diff(array_keys($proposal->getDirty()), $allowed) !== []) {
                throw new LogicException('Profile correction evidence is immutable.');
            }
            if ($proposal->getOriginal('status') !== 'pending') {
                throw new LogicException('Terminal profile correction proposals are immutable.');
            }
        });
        static::deleting(fn () => throw new LogicException('Profile correction proposals are immutable.'));
    }

    protected function casts(): array
    {
        return [
            'aggregate_revision' => 'integer',
            'observed_profile_revision' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(OldPathsProfileCorrectionReceipt::class, 'receipt_id');
    }

    public function reviewAction(): HasOne
    {
        return $this->hasOne(OldPathsProfileCorrectionReviewAction::class, 'proposal_id');
    }
}
