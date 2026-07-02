<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventSpeaker extends Model
{
    public const STATUSES = ['potential', 'pending', 'confirmed', 'declined', 'cancelled'];

    protected $fillable = ['event_id', 'event_year_id', 'person_id', 'status', 'notes', 'source'];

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
