<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class OldPathsProfileCorrectionReceiptAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Profile correction receipt attempts are immutable.'));
        static::deleting(fn () => throw new LogicException('Profile correction receipt attempts are immutable.'));
    }

    protected function casts(): array
    {
        return ['highest_applied_revision' => 'integer', 'failure_evidence' => 'array'];
    }
}
