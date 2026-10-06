<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class OldPathsProfileCorrectionReceipt extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Profile correction receipts are immutable.'));
        static::deleting(fn () => throw new LogicException('Profile correction receipts are immutable.'));
    }

    protected function casts(): array
    {
        return [
            'aggregate_revision' => 'integer',
            'highest_applied_revision' => 'integer',
            'failure_evidence' => 'array',
        ];
    }

    public function proposal(): HasOne
    {
        return $this->hasOne(OldPathsProfileCorrectionProposal::class, 'receipt_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(OldPathsProfileCorrectionReceiptAttempt::class, 'receipt_id');
    }
}
