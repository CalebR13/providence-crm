<?php

namespace App\Support;

use App\Models\Church;
use App\Models\EventAttendance;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\User;
use Illuminate\Support\Collection;

class EventAttendanceViewData
{
    public static function make(EventYear $eventYear, ?Church $selectedChurch = null): array
    {
        $user = auth()->user();
        $canViewGuestSpeakers = (bool) $user?->canAccessSegment(SegmentScope::GUEST_SPEAKERS);
        $canViewMinistry = (bool) $user?->canAccessSegment(SegmentScope::MINISTRY);
        $canManageAttendance = (bool) $user?->can(PermissionCatalog::EVENT_ATTENDANCE_EDIT);

        $eventYear->load('event');

        $selectedChurchAlreadyRecorded = $selectedChurch
            ? $eventYear->attendances()->whereNull('person_id')->where('church_id', $selectedChurch->id)->exists()
            : false;
        $selectedChurchPersonIds = $selectedChurch ? self::attendedPersonIdsForChurch($eventYear, $selectedChurch) : [];

        return [
            'eventYear' => $eventYear,
            'statuses' => EventAttendance::STATUSES,
            'speakerStatuses' => EventSpeaker::STATUSES,
            'speakerMinistryRoleOptions' => collect(Person::MINISTRY_ROLE_OPTIONS)->except('member')->all(),
            'selectedAttendanceChurch' => $selectedChurch,
            'churchPeople' => $selectedChurch ? self::allPeopleForAttendanceChurch($selectedChurch) : collect(),
            'selectedChurchPersonIds' => $selectedChurchPersonIds,
            'registeredCount' => $eventYear->attendances()->where('status', 'registered')->whereNotNull('person_id')->distinct('person_id')->count('person_id'),
            'attendedCount' => $eventYear->attendances()->where('status', 'attended')->whereNotNull('person_id')->distinct('person_id')->count('person_id'),
            'personCount' => $eventYear->attendances()->whereNotNull('person_id')->distinct('person_id')->count('person_id'),
            'churchCount' => $eventYear->attendances()->whereNotNull('church_id')->distinct('church_id')->count('church_id'),
            'canViewGuestSpeakers' => $canViewGuestSpeakers,
            'canViewMinistry' => $canViewMinistry,
            'canManageAttendance' => $canManageAttendance,
            'selectedChurchAlreadyRecorded' => $selectedChurchAlreadyRecorded,
            'attendanceRows' => self::attendanceRows($eventYear, $user, $canManageAttendance),
            'speakerRows' => self::speakerRows($eventYear, $canViewGuestSpeakers),
            'formatAttendanceValue' => fn (string $value): string => $value === 'mixed' ? 'Mixed' : str($value)->replace('_', ' ')->title()->toString(),
        ];
    }

    public static function groupPeople(EventYear $eventYear, Church $church): array
    {
        return [
            'eventYear' => $eventYear,
            'church' => $church,
            'attendances' => EventAttendance::query()
                ->where('event_year_id', $eventYear->id)
                ->where('church_id', $church->id)
                ->whereNotNull('person_id')
                ->with('person.recruitingProfile')
                ->get()
                ->sortBy(fn ($attendance) => str($attendance->person?->last_name.' '.$attendance->person?->first_name)->lower()->toString())
                ->values(),
        ];
    }

    public static function availablePeople(EventYear $eventYear, Church $church): array
    {
        return [
            'eventYear' => $eventYear,
            'church' => $church,
            'people' => self::peopleForAttendanceChurch($church, self::attendedPersonIds($eventYear)),
        ];
    }

    private static function attendanceRows(EventYear $eventYear, ?User $user, bool $canManageAttendance): Collection
    {
        $churchRows = EventAttendance::query()
            ->where('event_year_id', $eventYear->id)
            ->whereNotNull('church_id')
            ->with('church')
            ->get(['id', 'church_id', 'person_id', 'status'])
            ->groupBy('church_id')
            ->map(function (Collection $attendances) {
                $first = $attendances->first();
                $statuses = $attendances->pluck('status')->unique()->values();

                return [
                    'type' => 'church',
                    'church' => $first->church,
                    'attendee_count' => $attendances->whereNotNull('person_id')->pluck('person_id')->unique()->count(),
                    'status' => $statuses->count() === 1 ? $statuses->first() : 'mixed',
                    'official_attendance' => $attendances->firstWhere('person_id', null),
                    'sort' => $first->church?->display_name ?? 'ZZZ',
                ];
            });

        $personRows = EventAttendance::query()
            ->where('event_year_id', $eventYear->id)
            ->whereNull('church_id')
            ->when(! $canManageAttendance, fn ($query) => $query->whereIn('person_id', Person::query()->visibleToUser($user)->select('id')))
            ->with('person')
            ->get()
            ->map(fn (EventAttendance $attendance) => [
                'type' => 'person',
                'attendance' => $attendance,
                'attendee_count' => $attendance->person_id ? 1 : 0,
                'status' => $attendance->status,
                'sort' => $attendance->person ? $attendance->person->last_name.', '.$attendance->person->first_name : 'ZZZ',
            ]);

        return $churchRows->concat($personRows)->sortBy('sort')->values();
    }

    private static function speakerRows(EventYear $eventYear, bool $canViewGuestSpeakers): Collection
    {
        if (! $canViewGuestSpeakers) {
            return collect();
        }

        return EventSpeaker::query()
            ->where('event_year_id', $eventYear->id)
            ->with(['person.ministryProfile'])
            ->get()
            ->sortBy(fn (EventSpeaker $speaker) => $speaker->person ? $speaker->person->last_name.', '.$speaker->person->first_name : 'ZZZ')
            ->values();
    }

    private static function attendedPersonIds(EventYear $eventYear): array
    {
        return $eventYear->attendances()
            ->whereNotNull('person_id')
            ->pluck('person_id')
            ->all();
    }

    private static function attendedPersonIdsForChurch(EventYear $eventYear, Church $church): array
    {
        return $eventYear->attendances()
            ->where('church_id', $church->id)
            ->whereNotNull('person_id')
            ->pluck('person_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private static function allPeopleForAttendanceChurch(Church $church): Collection
    {
        return Person::query()
            ->select(['id', 'first_name', 'last_name', 'maiden_name', 'birthday', 'home_church_id'])
            ->with('recruitingProfile')
            ->where('home_church_id', $church->id)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    private static function peopleForAttendanceChurch(Church $church, array $excludePersonIds): Collection
    {
        return Person::query()
            ->select(['id', 'first_name', 'last_name', 'maiden_name', 'birthday', 'home_church_id'])
            ->with('recruitingProfile')
            ->where('home_church_id', $church->id)
            ->whereNotIn('id', $excludePersonIds)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }
}
