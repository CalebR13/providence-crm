<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class OldPathsRegistrationReceiptAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Registration receipt attempts are immutable.'));
        static::deleting(fn () => throw new LogicException('Registration receipt attempts are immutable.'));
    }

    protected function casts(): array
    {
        return [
            'highest_applied_revision' => 'integer',
            'retryable' => 'boolean',
            'failure_evidence' => 'array',
            'gap_from_revision' => 'integer',
            'gap_to_revision' => 'integer',
        ];
    }
}
