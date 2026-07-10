<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityTarget;
use App\Models\EventAttendance;
use App\Models\EventAttendanceStatusEvent;
use App\Models\EventSpeaker;
use App\Models\Note;
use App\Models\Person;
use App\Models\PersonChangeEvent;
use Illuminate\Support\Facades\DB;

class PersonActivityProjection
{
    public function recalculate(Person|int|null $person): void
    {
        $personId = $person instanceof Person ? $person->id : $person;

        if (! $personId) {
            return;
        }

        $lastContactedAt = $this->latestActivityAt($personId, communicationOnly: true);
        $lastEngagementAt = collect([
            $this->latestActivityAt($personId),
            $this->latestEventStatusAt($personId),
            $this->latestSpeakerAt($personId),
        ])->filter()->max();
        $lastTimelineAt = collect([
            $lastEngagementAt,
            $this->latestNoteAt($personId),
            $this->latestChurchAffiliationAt($personId),
            $this->latestChangeAt($personId),
        ])->filter()->max();

        DB::table('people')
            ->where('id', $personId)
            ->update([
                'last_contacted_at' => $lastContactedAt,
                'last_engagement_at' => $lastEngagementAt,
                'last_timeline_at' => $lastTimelineAt,
            ]);
    }

    public function recalculateMany(iterable $personIds): void
    {
        collect($personIds)
            ->filter()
            ->unique()
            ->each(fn (int $personId) => $this->recalculate($personId));
    }

    public function touchForActivity(Activity $activity): void
    {
        $this->recalculateMany($activity->targets()
            ->where('target_type', Person::class)
            ->pluck('target_id'));
    }

    public function touchForActivityTargets(iterable $targets): void
    {
        $this->recalculateMany(collect($targets)
            ->filter(fn ($target) => $target instanceof ActivityTarget && $target->target_type === Person::class)
            ->pluck('target_id'));
    }

    public function touchForAttendance(EventAttendance $attendance): void
    {
        $this->recalculate($attendance->person_id);
    }

    public function touchForAttendanceStatus(EventAttendanceStatusEvent $event): void
    {
        $this->recalculate($event->person_id);
    }

    public function touchForSpeaker(EventSpeaker $speaker): void
    {
        $this->recalculate($speaker->person_id);
    }

    public function touchForNote(Note $note): void
    {
        if ($note->notable_type === Person::class) {
            $this->recalculate((int) $note->notable_id);
        }
    }

    public function touchForChange(PersonChangeEvent $event): void
    {
        $this->recalculate($event->person_id);
    }

    private function latestActivityAt(int $personId, bool $communicationOnly = false): ?string
    {
        return DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->where('activity_targets.target_id', $personId)
            ->when($communicationOnly, fn ($query) => $query->where('activities.category', 'communication'))
            ->max('activities.occurred_at');
    }

    private function latestEventStatusAt(int $personId): ?string
    {
        return DB::table('event_attendance_status_events')
            ->where('person_id', $personId)
            ->whereIn('status', ['registered', 'attended'])
            ->max('occurred_at');
    }

    private function latestSpeakerAt(int $personId): ?string
    {
        return DB::table('event_speakers')
            ->leftJoin('event_years', 'event_years.id', '=', 'event_speakers.event_year_id')
            ->where('event_speakers.person_id', $personId)
            ->whereIn('event_speakers.status', ['confirmed', 'pending'])
            ->selectRaw('MAX(COALESCE(event_years.starts_at, event_speakers.updated_at, event_speakers.created_at)) as latest_at')
            ->value('latest_at');
    }

    private function latestNoteAt(int $personId): ?string
    {
        return DB::table('notes')
            ->where('notable_type', Person::class)
            ->where('notable_id', $personId)
            ->max('created_at');
    }

    private function latestChurchAffiliationAt(int $personId): ?string
    {
        return DB::table('church_affiliations')
            ->where('person_id', $personId)
            ->selectRaw('MAX(COALESCE(started_at, ended_at, updated_at, created_at)) as latest_at')
            ->value('latest_at');
    }

    private function latestChangeAt(int $personId): ?string
    {
        return DB::table('person_change_events')
            ->where('person_id', $personId)
            ->max('occurred_at');
    }
}
