<?php

namespace App\Services;

use App\Models\EventAttendance;
use App\Models\EventAttendanceStatusEvent;
use App\Models\ExternalReference;
use App\Models\User;
use Illuminate\Support\Carbon;

class EventAttendanceStatusRecorder
{
    public function __construct(private readonly PersonActivityProjection $projection) {}

    public function record(
        EventAttendance $attendance,
        string $status,
        Carbon|string|null $occurredAt = null,
        ?string $source = null,
        ?ExternalReference $externalReference = null,
        ?User $user = null,
        array $metadata = [],
    ): EventAttendanceStatusEvent {
        $key = [
            'event_attendance_id' => $attendance->id,
            'status' => $status,
        ];

        if ($externalReference) {
            $key['external_reference_id'] = $externalReference->id;
        }

        $event = EventAttendanceStatusEvent::query()->firstOrNew($key);
        $event->fill([
            'event_id' => $attendance->event_id,
            'event_year_id' => $attendance->event_year_id,
            'person_id' => $attendance->person_id,
            'church_id' => $attendance->church_id,
            'status' => $status,
            'occurred_at' => $occurredAt ?: $attendance->occurred_at ?: $attendance->eventYear?->starts_at ?: $attendance->created_at,
            'source' => $source ?: $attendance->source,
            'external_reference_id' => $externalReference?->id ?: $attendance->external_reference_id,
            'created_by' => $user?->id,
            'metadata' => $metadata ?: null,
        ]);
        $event->save();

        $this->projection->touchForAttendanceStatus($event);

        return $event;
    }

    public function recordCurrent(EventAttendance $attendance, ?User $user = null, array $metadata = []): EventAttendanceStatusEvent
    {
        return $this->record(
            attendance: $attendance,
            status: $attendance->status,
            occurredAt: $attendance->occurred_at,
            source: $attendance->source,
            externalReference: $attendance->externalReference,
            user: $user,
            metadata: $metadata,
        );
    }
}
