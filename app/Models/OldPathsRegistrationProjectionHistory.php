<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class OldPathsRegistrationProjectionHistory extends Model
{
    public $timestamps = false;

    protected $table = 'old_paths_registration_projection_history';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Registration projection history is immutable.'));
        static::deleting(fn () => throw new LogicException('Registration projection history is immutable.'));
    }

    protected function casts(): array
    {
        return [
            'aggregate_revision' => 'integer',
            'projection' => 'array',
            'applied_at' => 'datetime',
        ];
    }
}
