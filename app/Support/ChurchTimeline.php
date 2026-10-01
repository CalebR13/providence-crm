<?php

namespace App\Support;

use App\Models\ActivityTarget;
use App\Models\Church;
use App\Models\EventAttendanceStatusEvent;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ChurchTimeline
{
    public function itemsFor(Church $church, ?User $user = null): Collection
    {
        $notes = $church->notes()
            ->with('creator:id,name')
            ->latest()
            ->get()
            ->toBase()
            ->map(fn ($note) => [
                'type' => 'note',
                'label' => 'Note',
                'body' => $note->body,
                'format' => $note->format,
                'occurred_at' => $note->created_at,
                'occurred_at_display' => LocalDateTime::format($note->created_at),
                'meta' => $note->creator?->name ?: 'Authored note',
            ]);

        $activities = ActivityTarget::query()
            ->with('activity.creator:id,name')
            ->where('target_type', Church::class)
            ->where('target_id', $church->id)
            ->get()
            ->toBase()
            ->map(fn (ActivityTarget $target) => [
                'type' => 'activity',
                'label' => $target->activity->title ?: str($target->activity->type)->replace('_', ' ')->title()->toString(),
                'body' => $target->activity->body,
                'format' => 'markdown',
                'occurred_at' => $target->activity->occurred_at,
                'occurred_at_display' => LocalDateTime::format($target->activity->occurred_at),
                'meta' => collect([
                    str($target->activity->type)->replace('_', ' ')->title()->toString(),
                    $target->activity->creator?->name,
                ])->filter()->join(' · '),
            ]);

        $eventStatuses = EventAttendanceStatusEvent::query()
            ->with('event:id,name,type', 'eventYear:id,event_id,year,name,starts_at', 'person:id,first_name,last_name')
            ->where('church_id', $church->id)
            ->when($user && ! $user->isSystemAdmin(), fn (Builder $query) => $query->where(function (Builder $query) use ($user): void {
                $query->whereNull('person_id')->orWhereIn('person_id', Person::query()->visibleToUser($user)->select('id'));
            }))
            ->get()
            ->toBase()
            ->map(fn (EventAttendanceStatusEvent $event) => [
                'type' => 'event_status',
                'label' => 'Event '.str($event->status)->replace('_', ' ')->title()->toString(),
                'body' => $event->eventYear?->display_name ?: $event->event?->name,
                'format' => 'plain',
                'occurred_at' => $event->occurred_at ?? $event->eventYear?->starts_at ?? $event->created_at,
                'occurred_at_display' => LocalDateTime::formatStoredDate($event->occurred_at ?? $event->eventYear?->starts_at ?? $event->created_at),
                'meta' => $event->person?->full_name,
            ]);

        $affiliations = $church->affiliations()
            ->when($user, fn (Builder $query) => $query->whereIn('person_id', Person::query()->visibleToUser($user)->select('id')))
            ->with('person:id,first_name,last_name')
            ->get()
            ->toBase()
            ->map(fn ($affiliation) => [
                'type' => 'church_affiliation',
                'label' => $affiliation->is_current ? 'Current Affiliation' : 'Past Affiliation',
                'body' => $affiliation->person?->full_name,
                'format' => 'plain',
                'occurred_at' => $affiliation->started_at ?? $affiliation->ended_at ?? $affiliation->updated_at ?? $affiliation->created_at,
                'occurred_at_display' => LocalDateTime::formatStoredDate($affiliation->started_at ?? $affiliation->ended_at ?? $affiliation->updated_at ?? $affiliation->created_at),
                'meta' => collect([$affiliation->title, $affiliation->dateRangeLabel()])->filter()->join(' · '),
            ]);

        return $notes
            ->merge($activities)
            ->merge($eventStatuses)
            ->merge($affiliations)
            ->sortByDesc('occurred_at')
            ->values();
    }
}
