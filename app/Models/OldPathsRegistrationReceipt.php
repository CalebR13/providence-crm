<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class OldPathsRegistrationReceipt extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Registration receipts are immutable.'));
        static::deleting(fn () => throw new LogicException('Registration receipts are immutable.'));
    }

    protected function casts(): array
    {
        return [
            'aggregate_revision' => 'integer',
            'highest_applied_revision' => 'integer',
            'retryable' => 'boolean',
            'failure_evidence' => 'array',
            'gap_from_revision' => 'integer',
            'gap_to_revision' => 'integer',
            'affected_stable_ids' => 'array',
        ];
    }

    public function credential(): BelongsTo
    {
        return $this->belongsTo(IntegrationCredential::class, 'integration_credential_id');
    }

    public function history(): HasOne
    {
        return $this->hasOne(OldPathsRegistrationProjectionHistory::class, 'receipt_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(OldPathsRegistrationReceiptAttempt::class, 'receipt_id');
    }
}
