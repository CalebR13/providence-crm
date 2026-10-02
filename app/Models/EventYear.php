<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class EventYear extends Model
{
    public const STATUSES = ['planned', 'open', 'completed', 'cancelled'];

    protected $attributes = [
        'revision' => 1,
        'old_paths_exposed' => false,
    ];

    protected $fillable = ['event_id', 'year', 'name', 'starts_at', 'ends_at', 'location', 'status', 'source', 'old_paths_exposed'];

    protected static function booted(): void
    {
        static::creating(function (EventYear $eventYear): void {
            $eventYear->public_uuid ??= (string) Str::uuid();
        });

        static::updating(function (EventYear $eventYear): void {
            if ($eventYear->getOriginal('public_uuid')) {
                $eventYear->public_uuid = $eventYear->getOriginal('public_uuid');
            }

            $representedFields = ['event_id', 'year', 'name', 'starts_at', 'ends_at', 'location'];
            if (array_intersect($representedFields, array_keys($eventYear->getDirty())) !== []) {
                $eventYear->revision = (int) $eventYear->getOriginal('revision') + 1;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'old_paths_exposed' => 'boolean',
            'revision' => 'integer',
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
