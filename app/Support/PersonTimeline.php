<?php

namespace App\Support;

use App\Models\ActivityTarget;
use App\Models\EventAttendance;
use App\Models\EventAttendanceStatusEvent;
use App\Models\EventSpeaker;
use App\Models\Person;
use App\Models\PersonChangeEvent;
use App\Models\User;
use Illuminate\Support\Collection;

class PersonTimeline
{
    public function itemsFor(Person $person, ?User $user = null): Collection
    {
        $user ??= auth()->user();
        $canViewRecruiting = ! $user || $user->canAccessSegment('recruiting');
        $canViewAcademic = ! $user || $user->canAccessSegment('academic');
        $canViewMinistry = ! $user || $user->canAccessSegment('ministry');
        $canViewGuestSpeakers = ! $user || $user->canAccessSegment('guest_speakers');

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

        $eventStatuses = EventAttendanceStatusEvent::query()
            ->with('event:id,name,type', 'eventYear:id,event_id,year,name,starts_at', 'church:id,name,address_city,address_state')
            ->where('person_id', $person->id)
            ->get()
            ->toBase()
            ->map(fn (EventAttendanceStatusEvent $event) => [
                'type' => 'event_status',
                'id' => $event->id,
                'label' => 'Event '.str($event->status)->replace('_', ' ')->title()->toString(),
                'body' => $event->eventYear?->display_name ?: $event->event?->name,
                'format' => 'plain',
                'occurred_at' => $event->occurred_at ?? $event->eventYear?->starts_at ?? $event->created_at,
                'occurred_at_display' => LocalDateTime::formatStoredDate($event->occurred_at ?? $event->eventYear?->starts_at ?? $event->created_at),
                'occurred_at_date' => LocalDateTime::formatStoredDate($event->occurred_at ?? $event->eventYear?->starts_at ?? $event->created_at, 'M j'),
                'occurred_at_time' => null,
                'occurred_at_year' => LocalDateTime::formatStoredDate($event->occurred_at ?? $event->eventYear?->starts_at ?? $event->created_at, 'Y'),
                'occurred_at_full' => LocalDateTime::formatStoredDate($event->occurred_at ?? $event->eventYear?->starts_at ?? $event->created_at, 'F j, Y'),
                'created_by' => null,
                'activity_icon' => 'calendar-days',
                'actor_label' => null,
                'meta' => collect([
                    $event->church?->display_name,
                ])->filter()->join(' · '),
            ]);

        $attendanceFallback = EventAttendance::query()
            ->with('event:id,name,type', 'eventYear:id,event_id,year,name,starts_at', 'church:id,name,address_city,address_state')
            ->where('person_id', $person->id)
            ->whereDoesntHave('statusEvents')
            ->get()
            ->toBase()
            ->map(fn (EventAttendance $attendance) => [
                'type' => 'event_status',
                'id' => $attendance->id,
                'label' => 'Event '.str($attendance->status)->replace('_', ' ')->title()->toString(),
                'body' => $attendance->eventYear?->display_name ?: $attendance->event?->name,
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
                'meta' => collect([$attendance->church?->display_name])->filter()->join(' · '),
            ]);

        $speakers = $canViewGuestSpeakers ? EventSpeaker::query()
            ->with('event:id,name,type', 'eventYear:id,event_id,year,name,starts_at')
            ->where('person_id', $person->id)
            ->get()
            ->toBase()
            ->map(fn (EventSpeaker $speaker) => [
                'type' => 'speaker',
                'id' => $speaker->id,
                'label' => 'Speaker '.str($speaker->status)->replace('_', ' ')->title()->toString(),
                'body' => collect([$speaker->eventYear?->display_name ?: $speaker->event?->name, $speaker->notes])->filter()->join("\n\n"),
                'format' => 'plain',
                'occurred_at' => $speaker->eventYear?->starts_at ?? $speaker->updated_at ?? $speaker->created_at,
                'occurred_at_display' => LocalDateTime::formatStoredDate($speaker->eventYear?->starts_at ?? $speaker->updated_at ?? $speaker->created_at),
                'occurred_at_date' => LocalDateTime::formatStoredDate($speaker->eventYear?->starts_at ?? $speaker->updated_at ?? $speaker->created_at, 'M j'),
                'occurred_at_time' => null,
                'occurred_at_year' => LocalDateTime::formatStoredDate($speaker->eventYear?->starts_at ?? $speaker->updated_at ?? $speaker->created_at, 'Y'),
                'occurred_at_full' => LocalDateTime::formatStoredDate($speaker->eventYear?->starts_at ?? $speaker->updated_at ?? $speaker->created_at, 'F j, Y'),
                'created_by' => null,
                'activity_icon' => 'mic',
                'actor_label' => null,
                'meta' => $speaker->event?->name,
            ]) : collect();

        $affiliations = $canViewMinistry ? $person->churchAffiliations()
            ->with('church:id,name,address_city,address_state')
            ->get()
            ->toBase()
            ->map(fn ($affiliation) => [
                'type' => 'church_affiliation',
                'id' => $affiliation->id,
                'label' => $affiliation->is_current ? 'Current Church Affiliation' : 'Past Church Affiliation',
                'body' => $affiliation->church?->display_name,
                'format' => 'plain',
                'occurred_at' => $affiliation->started_at ?? $affiliation->ended_at ?? $affiliation->updated_at ?? $affiliation->created_at,
                'occurred_at_display' => LocalDateTime::formatStoredDate($affiliation->started_at ?? $affiliation->ended_at ?? $affiliation->updated_at ?? $affiliation->created_at),
                'occurred_at_date' => LocalDateTime::formatStoredDate($affiliation->started_at ?? $affiliation->ended_at ?? $affiliation->updated_at ?? $affiliation->created_at, 'M j'),
                'occurred_at_time' => null,
                'occurred_at_year' => LocalDateTime::formatStoredDate($affiliation->started_at ?? $affiliation->ended_at ?? $affiliation->updated_at ?? $affiliation->created_at, 'Y'),
                'occurred_at_full' => LocalDateTime::formatStoredDate($affiliation->started_at ?? $affiliation->ended_at ?? $affiliation->updated_at ?? $affiliation->created_at, 'F j, Y'),
                'created_by' => null,
                'activity_icon' => 'church',
                'actor_label' => null,
                'meta' => collect([$affiliation->title, $affiliation->dateRangeLabel()])->filter()->join(' · '),
            ]) : collect();

        $changes = PersonChangeEvent::query()
            ->with('creator:id,name')
            ->where('person_id', $person->id)
            ->when(! $canViewRecruiting, fn ($query) => $query
                ->where('event_type', 'not like', 'recruiting%')
                ->where(fn ($query) => $query->whereNull('field')->orWhereNotIn('field', ['engagement_stage', 'recruiter_id', 'hs_grad_year', 'origin', 'majors_of_interest', 'recruiting_tags'])))
            ->when(! $canViewAcademic, fn ($query) => $query
                ->where('event_type', 'not like', 'academic%')
                ->where(fn ($query) => $query->whereNull('field')->orWhereNotIn('field', ['student_status', 'pbc_grad_year', 'major_studied', 'completion_status'])))
            ->when(! $canViewMinistry, fn ($query) => $query
                ->where('event_type', 'not like', 'ministry%')
                ->where(fn ($query) => $query->whereNull('field')->orWhereNotIn('field', ['ministry_role'])))
            ->when(! $canViewGuestSpeakers, fn ($query) => $query
                ->where('event_type', 'not like', 'guest_speaker%')
                ->where(fn ($query) => $query->whereNull('field')->orWhereNotIn('field', ['guest_speaker'])))
            ->get()
            ->toBase()
            ->map(fn (PersonChangeEvent $event) => [
                'type' => 'change',
                'id' => $event->id,
                'label' => str($event->event_type)->replace('_', ' ')->title()->toString(),
                'body' => $event->summary,
                'format' => 'plain',
                'occurred_at' => $event->occurred_at,
                'occurred_at_display' => LocalDateTime::format($event->occurred_at),
                'occurred_at_date' => LocalDateTime::format($event->occurred_at, 'M j'),
                'occurred_at_time' => LocalDateTime::format($event->occurred_at, 'g:i A'),
                'occurred_at_year' => LocalDateTime::format($event->occurred_at, 'Y'),
                'occurred_at_full' => LocalDateTime::format($event->occurred_at, 'F j, Y g:i A'),
                'created_by' => $event->created_by,
                'activity_icon' => 'history',
                'actor_label' => $event->creator?->name,
                'meta' => collect(['Profile change', $event->creator?->name])->filter()->join(' · '),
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
            ->merge($eventStatuses)
            ->merge($attendanceFallback)
            ->merge($speakers)
            ->merge($affiliations)
            ->merge($changes)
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
            'speaker' => 'mic',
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
