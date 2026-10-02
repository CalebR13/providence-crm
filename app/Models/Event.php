<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class Event extends Model
{
    public const TYPES = ['camp', 'conference', 'church_service', 'tour_stop', 'college_event', 'other'];

    public const TARGET_AUDIENCES = ['teens', 'kids', 'men', 'ladies', 'families', 'pastors', 'college', 'general'];

    protected $fillable = ['name', 'type', 'target_audience', 'default_location', 'active', 'season', 'starts_at', 'ends_at', 'location', 'source'];

    protected static function booted(): void
    {
        static::creating(function (Event $event): void {
            $event->public_uuid ??= (string) Str::uuid();
        });

        static::updating(function (Event $event): void {
            if ($event->getOriginal('public_uuid')) {
                $event->public_uuid = $event->getOriginal('public_uuid');
            }
        });

        static::updated(function (Event $event): void {
            if ($event->wasChanged(['name', 'default_location'])) {
                $event->years()->increment('revision');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'active' => 'boolean',
        ];
    }

    public function years(): HasMany
    {
        return $this->hasMany(EventYear::class)->orderByDesc('year');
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

    public function yearAttendances(): HasManyThrough
    {
        return $this->hasManyThrough(EventAttendance::class, EventYear::class);
    }

    public function activityTargets(): MorphMany
    {
        return $this->morphMany(ActivityTarget::class, 'target');
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }
}
