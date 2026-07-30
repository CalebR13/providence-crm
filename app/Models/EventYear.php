<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class EventYear extends Model
{
    public const STATUSES = ['planned', 'open', 'completed', 'cancelled'];

    protected $fillable = ['event_id', 'year', 'name', 'starts_at', 'ends_at', 'location', 'status', 'source'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(EventAttendance::class);
    }

    public function attendanceStatusEvents(): HasMany
    {
        return $this->hasMany(EventAttendanceStatusEvent::class);
    }

    public function speakers(): HasMany
    {
        return $this->hasMany(EventSpeaker::class);
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name ?: trim($this->event->name.' '.$this->year);
    }
}
