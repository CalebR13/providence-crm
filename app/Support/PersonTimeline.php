<?php

namespace App\Support;

use App\Models\ActivityTarget;
use App\Models\EventAttendance;
use App\Models\Person;
use Illuminate\Support\Collection;

class PersonTimeline
{
    public function itemsFor(Person $person): Collection
    {
        $notes = $person->notes()
            ->with('creator:id,name')
            ->latest()
            ->get()
            ->toBase()
            ->map(fn ($note) => [
                'type' => 'note',
                'id' => $note->id,
                'label' => 'Note',
                'body' => $note->body,
                'format' => $note->format,
                'occurred_at' => $note->created_at,
                'occurred_at_display' => LocalDateTime::format($note->created_at),
                'occurred_at_date' => LocalDateTime::format($note->created_at, 'M j'),
                'occurred_at_time' => LocalDateTime::format($note->created_at, 'g:i A'),
                'occurred_at_year' => LocalDateTime::format($note->created_at, 'Y'),
                'occurred_at_full' => LocalDateTime::format($note->created_at, 'F j, Y g:i A'),
                'created_by' => $note->created_by,
                'actor_label' => $note->creator?->name,
                'meta' => $note->creator?->name ?: 'Authored note',
            ]);

        $activities = ActivityTarget::query()
            ->with('activity.creator:id,name')
            ->where('target_type', Person::class)
            ->where('target_id', $person->id)
            ->get()
            ->toBase()
            ->map(fn (ActivityTarget $target) => [
                'type' => 'activity',
                'id' => $target->activity->id,
                'label' => $target->activity->title ?: str($target->activity->type)->replace('_', ' ')->title()->toString(),
                'body' => $target->activity->body,
                'format' => 'markdown',
                'occurred_at' => $target->activity->occurred_at,
                'occurred_at_display' => LocalDateTime::format($target->activity->occurred_at),
                'occurred_at_date' => LocalDateTime::format($target->activity->occurred_at, 'M j'),
                'occurred_at_time' => LocalDateTime::format($target->activity->occurred_at, 'g:i A'),
                'occurred_at_year' => LocalDateTime::format($target->activity->occurred_at, 'Y'),
                'occurred_at_full' => LocalDateTime::format($target->activity->occurred_at, 'F j, Y g:i A'),
                'created_by' => $target->activity->created_by,
                'activity_label' => str($target->activity->type)->replace('_', ' ')->title()->toString(),
                'activity_icon' => $this->activityIcon($target->activity->type, $target->activity->category),
                'actor_label' => $target->activity->creator?->name,
                'meta' => collect([
                    str($target->activity->type)->replace('_', ' ')->title()->toString(),
                    $target->activity->creator?->name,
                ])->filter()->join(' · '),
            ]);

        $attendances = EventAttendance::query()
            ->with('event:id,name,type', 'eventYear:id,event_id,year,name,starts_at', 'church:id,name,address_city,address_state')
            ->where('person_id', $person->id)
            ->get()
            ->toBase()
            ->map(fn (EventAttendance $attendance) => [
                'type' => 'attendance',
                'id' => $attendance->id,
                'label' => 'Event '.$attendance->status,
                'body' => collect([$attendance->event->name, $attendance->eventYear?->year])->filter()->join(' '),
                'format' => 'plain',
                'occurred_at' => $attendance->occurred_at ?? $attendance->eventYear?->starts_at ?? $attendance->created_at,
                'occurred_at_display' => LocalDateTime::formatStoredDate($attendance->occurred_at ?? $attendance->eventYear?->starts_at ?? $attendance->created_at),
                'occurred_at_date' => LocalDateTime::formatStoredDate($attendance->occurred_at ?? $attendance->eventYear?->starts_at ?? $attendance->created_at, 'M j'),
                'occurred_at_time' => null,
                'occurred_at_year' => LocalDateTime::formatStoredDate($attendance->occurred_at ?? $attendance->eventYear?->starts_at ?? $attendance->created_at, 'Y'),
                'occurred_at_full' => LocalDateTime::formatStoredDate($attendance->occurred_at ?? $attendance->eventYear?->starts_at ?? $attendance->created_at, 'F j, Y'),
                'created_by' => null,
                'activity_icon' => 'calendar-days',
                'actor_label' => null,
                'meta' => collect([
                    $attendance->church?->display_name,
                ])->filter()->join(' · '),
            ]);

        if ($notes->isEmpty() && filled($person->notes)) {
            $notes->push([
                'type' => 'note',
                'id' => null,
                'label' => 'Legacy note',
                'body' => $person->notes,
                'format' => 'plain',
                'occurred_at' => $person->updated_at,
                'occurred_at_display' => LocalDateTime::format($person->updated_at),
                'occurred_at_date' => LocalDateTime::format($person->updated_at, 'M j'),
                'occurred_at_time' => LocalDateTime::format($person->updated_at, 'g:i A'),
                'occurred_at_year' => LocalDateTime::format($person->updated_at, 'Y'),
                'occurred_at_full' => LocalDateTime::format($person->updated_at, 'F j, Y g:i A'),
                'created_by' => null,
                'actor_label' => null,
                'meta' => 'Legacy context',
            ]);
        }

        return $notes
            ->merge($activities)
            ->merge($attendances)
            ->sortByDesc('occurred_at')
            ->values();
    }

    private function activityIcon(?string $type, ?string $category): string
    {
        return match ($type) {
            'call' => 'phone',
            'email' => 'mail',
            'text_sms' => 'message-square',
            'event' => 'calendar-days',
            'meeting' => 'users',
            'campus_visit', 'church_presentation', 'info_session', 'pbc_tour', 'tour_stop' => 'map-pin',
            default => match ($category) {
                'communication' => 'message-square',
                'visit' => 'map-pin',
                'outreach' => 'target',
                default => 'activity',
            },
        };
    }
}
