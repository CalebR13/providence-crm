<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OldPathsSpeakerFeedItem extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        $protect = fn () => throw new \LogicException('Speaker feed snapshot items are immutable.');

        static::updating($protect);
        static::deleting($protect);
    }

    protected function casts(): array
    {
        return ['projection' => 'array'];
    }
}
