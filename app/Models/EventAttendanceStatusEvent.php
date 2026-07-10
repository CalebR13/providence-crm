<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventAttendanceStatusEvent extends Model
{
    protected $fillable = [
        'event_attendance_id',
        'event_id',
        'event_year_id',
        'person_id',
        'church_id',
        'status',
        'occurred_at',
        'source',
        'external_reference_id',
        'created_by',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(EventAttendance::class, 'event_attendance_id');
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
