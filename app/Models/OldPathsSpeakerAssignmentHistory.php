<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OldPathsSpeakerAssignmentHistory extends Model
{
    protected $table = 'old_paths_speaker_assignment_history';

    protected $guarded = [];

    protected static function booted(): void
    {
        $protect = fn () => throw new \LogicException('Speaker assignment projection history is append-only.');

        static::updating($protect);
        static::deleting($protect);
    }

    protected function casts(): array
    {
        return [
            'projection' => 'array',
            'projected_at' => 'datetime',
            'assignment_revision' => 'integer',
        ];
    }
}
