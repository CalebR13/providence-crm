<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OldPathsSpeakerFeedSnapshot extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        $protect = fn () => throw new \LogicException('Speaker feed snapshots are immutable.');

        static::updating($protect);
        static::deleting($protect);
    }

    protected function casts(): array
    {
        return [
            'occurrence_revision' => 'integer',
            'feed_revision' => 'integer',
            'generated_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OldPathsSpeakerFeedItem::class, 'feed_snapshot_id')->orderBy('position');
    }
}
