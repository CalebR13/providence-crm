<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventAttendance extends Model
{
    public const STATUSES = ['registered', 'attended', 'cancelled', 'declined', 'no_show'];

    protected $fillable = ['event_id', 'event_year_id', 'person_id', 'church_id', 'status', 'occurred_at', 'source', 'metadata', 'external_reference_id'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'metadata' => 'array',
        ];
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

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function externalReference(): BelongsTo
    {
        return $this->belongsTo(ExternalReference::class);
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(EventAttendanceStatusEvent::class);
    }
}
