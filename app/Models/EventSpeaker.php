<?php

namespace App\Models;

use App\Services\OldPathsSpeakerFeedService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EventSpeaker extends Model
{
    public const STATUSES = ['potential', 'pending', 'confirmed', 'declined', 'cancelled'];

    protected $fillable = ['event_id', 'event_year_id', 'person_id', 'status', 'notes', 'source'];

    protected static function booted(): void
    {
        static::creating(function (EventSpeaker $speaker): void {
            $speaker->public_uuid ??= (string) Str::uuid();
        });

        static::updating(function (EventSpeaker $speaker): void {
            if ($speaker->getOriginal('public_uuid')) {
                $speaker->public_uuid = $speaker->getOriginal('public_uuid');
            }

            if ($speaker->getOriginal('status') === 'confirmed' && $speaker->status !== 'confirmed') {
                app(OldPathsSpeakerFeedService::class)->recordWithdrawal($speaker, $speaker->status);
            }
        });

        static::deleting(function (EventSpeaker $speaker): void {
            if ($speaker->status === 'confirmed') {
                app(OldPathsSpeakerFeedService::class)->recordWithdrawal($speaker, 'removed');
            }
        });
    }

    protected function casts(): array
    {
        return ['assignment_revision' => 'integer'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function eventYear(): BelongsTo
    {
        return $this->belongsTo(EventYear::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
