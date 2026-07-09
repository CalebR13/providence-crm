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
                'created_by' => $note->created_by,
                'meta' => $note->creator?->name ? 'By '.$note->creator->name : 'Authored note',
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
                'created_by' => $target->activity->created_by,
                'meta' => collect([
                    str($target->activity->type)->replace('_', ' ')->title()->toString(),
                    str($target->activity->category)->replace('_', ' ')->title()->toString(),
                    $target->role ? str($target->role)->replace('_', ' ')->title()->toString() : null,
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
                'created_by' => null,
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
                'created_by' => null,
                'meta' => 'Legacy people.notes',
            ]);
        }

        return $notes
            ->merge($activities)
            ->merge($attendances)
            ->sortByDesc('occurred_at')
            ->values();
    }
}
