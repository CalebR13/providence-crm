<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class OldPathsProfileCorrectionReviewAction extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Profile correction review actions are immutable.'));
        static::deleting(fn () => throw new LogicException('Profile correction review actions are immutable.'));
    }

    protected function casts(): array
    {
        return [
            'prior_profile_revision' => 'integer',
            'current_profile_revision' => 'integer',
            'resulting_profile_revision' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }
}
