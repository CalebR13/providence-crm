<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\EventAttendance;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Services\EventAttendanceStatusRecorder;
use App\Services\PersonActivityProjection;
use App\Services\PersonHistoryRecorder;
use App\Support\EventAttendanceViewData;
use App\Support\LocalDateTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EventAttendanceController extends Controller
{
    public function store(Request $request, EventYear $event): RedirectResponse|Response|View
    {
        $validated = $request->validate([
            'person_id' => ['nullable', 'exists:people,id', 'required_without_all:church_id,person_ids'],
            'person_ids' => ['nullable', 'array', 'min:1', 'required_without_all:person_id,church_id'],
            'person_ids.*' => ['integer', 'exists:people,id'],
            'church_id' => ['nullable', 'exists:churches,id', 'required_without_all:person_id,person_ids'],
            'status' => ['required', Rule::in(EventAttendance::STATUSES)],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $occurredAt = filled($validated['occurred_at'] ?? null)
            ? LocalDateTime::fromDateInput($validated['occurred_at'])
            : $event->starts_at;

        if ($request->has('person_ids')) {
            $personIds = collect($validated['person_ids'])->map(fn ($id) => (int) $id)->unique()->values();
            $existingPersonIds = $event->attendances()->whereIn('person_id', $personIds)->pluck('person_id');
            $statusRecorder = app(EventAttendanceStatusRecorder::class);

            foreach ($personIds->diff($existingPersonIds) as $personId) {
                $attendance = $event->attendances()->create([
                    'event_id' => $event->event_id,
                    'event_year_id' => $event->id,
                    'person_id' => $personId,
                    'status' => $validated['status'],
                    'occurred_at' => $occurredAt,
                    'source' => 'manual',
                ]);
                $statusRecorder->recordCurrent($attendance->load('eventYear', 'externalReference'), $request->user());
            }

            if ($this->isHtmx($request)) {
                return $this->attendanceUpdateResponse($event);
            }

            return redirect()->route('events.show', $event)
                ->with('status', 'Attendance added successfully.');
        }

        $validated['event_id'] = $event->event_id;
        $validated['event_year_id'] = $event->id;
        $validated['occurred_at'] = $occurredAt;

        $this->ensureNotDuplicate($event, $validated);

        $attendance = $event->attendances()->create($validated + ['source' => 'manual']);
        app(EventAttendanceStatusRecorder::class)->recordCurrent($attendance->load('eventYear', 'externalReference'), $request->user());

        if ($this->isHtmx($request)) {
            if ($this->isAttendanceTarget($request)) {
                return $this->attendanceTargetResponse($event, ! empty($validated['church_id']) ? Church::query()->find($validated['church_id']) : null);
            }

            return $this->attendanceUpdateResponse($event, ! empty($validated['church_id']) ? Church::query()->find($validated['church_id']) : null);
        }

        return redirect()->route('events.show', $event)
            ->with('status', 'Attendance added successfully.');
    }

    public function bulkStore(Request $request, EventYear $event): RedirectResponse|Response|View
    {
        $validated = $request->validate([
            'church_id' => ['required', 'exists:churches,id'],
            'person_ids' => ['nullable', 'array'],
            'person_ids.*' => ['integer', 'exists:people,id'],
            'include_church' => ['nullable', 'boolean'],
            'status' => ['required', Rule::in(EventAttendance::STATUSES)],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $personIds = collect($validated['person_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $includeChurch = (bool) ($validated['include_church'] ?? false);

        $people = Person::query()
            ->whereIn('id', $personIds)
            ->where('home_church_id', $validated['church_id'])
            ->pluck('id');

        if ($people->count() !== $personIds->count()) {
            throw ValidationException::withMessages([
                'person_ids' => 'Selected people must belong to the selected church.',
            ]);
        }

        $occurredAt = filled($validated['occurred_at'] ?? null)
            ? LocalDateTime::fromDateInput($validated['occurred_at'])
            : $event->starts_at;
        $churchId = (int) $validated['church_id'];

        if ($includeChurch) {
            $churchAttendance = $event->attendances()->updateOrCreate([
                'event_year_id' => $event->id,
                'church_id' => $churchId,
                'person_id' => null,
            ], [
                'event_id' => $event->event_id,
                'status' => $validated['status'],
                'occurred_at' => $occurredAt,
                'source' => 'manual',
            ]);
            app(EventAttendanceStatusRecorder::class)->recordCurrent($churchAttendance->load('eventYear', 'externalReference'), $request->user());
        } else {
            $event->attendances()
                ->where('church_id', $churchId)
                ->whereNull('person_id')
                ->delete();
        }

        $removedPersonIds = $event->attendances()
            ->where('church_id', $churchId)
            ->whereNotNull('person_id')
            ->whereNotIn('person_id', $personIds)
            ->pluck('person_id');

        $event->attendances()
            ->where('church_id', $churchId)
            ->whereNotNull('person_id')
            ->whereNotIn('person_id', $personIds)
            ->delete();
        app(PersonActivityProjection::class)->recalculateMany($removedPersonIds);

        foreach ($personIds as $personId) {
            $attendance = $event->attendances()->updateOrCreate([
                'event_year_id' => $event->id,
                'church_id' => $churchId,
                'person_id' => $personId,
            ], [
                'event_id' => $event->event_id,
                'status' => $validated['status'],
                'occurred_at' => $occurredAt,
                'source' => 'manual',
            ]);
            app(EventAttendanceStatusRecorder::class)->recordCurrent($attendance->load('eventYear', 'externalReference'), $request->user());
        }

        if ($this->isHtmx($request)) {
            if ($this->isAttendanceTarget($request)) {
                return $this->attendanceTargetResponse($event, Church::query()->find($churchId));
            }

            return $this->attendanceUpdateResponse($event, Church::query()->find($churchId));
        }

        return redirect()->route('events.show', $event)
            ->with('status', 'Church attendance updated successfully.');
    }

    public function destroy(Request $request, EventAttendance $eventAttendance): RedirectResponse|Response|View
    {
        $event = $eventAttendance->eventYear;
        $church = $eventAttendance->church;
        $personId = $eventAttendance->person_id;
        $eventAttendance->delete();
        app(PersonActivityProjection::class)->recalculate($personId);

        if ($event && $this->isHtmx($request)) {
            return $this->attendanceTargetResponse($event, $church);
        }

        return $event
            ? redirect()->route('events.show', $event)->with('status', 'Attendance removed successfully.')
            : redirect()->route('events.index')->with('status', 'Attendance removed successfully.');
    }

    public function destroySpeaker(Request $request, EventSpeaker $eventSpeaker): RedirectResponse|Response|View
    {
        $this->authorizeSpeakerAccess($request, $eventSpeaker);

        $event = $eventSpeaker->eventYear;
        $personId = $eventSpeaker->person_id;
        if ($person = $eventSpeaker->person) {
            app(PersonHistoryRecorder::class)->record(
                $person,
                'event_speaker_removed',
                $person->full_name.' was removed as a speaker for '.$event?->display_name.'.',
                subject: $eventSpeaker,
                user: $request->user(),
            );
        }
        $eventSpeaker->delete();
        app(PersonActivityProjection::class)->recalculate($personId);

        if ($event && $this->isHtmx($request)) {
            if ($request->headers->get('HX-Target') === 'record-drawer') {
                return $this->speakerUpdateResponse($event, closeDrawer: true);
            }

            return $this->speakersCard($event);
        }

        return $event
            ? redirect()->route('events.show', $event)->with('status', 'Speaker removed successfully.')
            : redirect()->route('events.index')->with('status', 'Speaker removed successfully.');
    }

    public function groupPeople(EventYear $event, Church $church): View
    {
        return view('events._attendance-group-people', EventAttendanceViewData::groupPeople($event, $church));
    }

    public function availableGroupPeople(EventYear $event, Church $church): View
    {
        return view('events._attendance-group-available-people', EventAttendanceViewData::availablePeople($event, $church));
    }

    public function churchDrawer(Request $request, EventYear $event): View
    {
        $churchId = (int) $request->query('attendance_church_id', 0);
        $church = $churchId > 0 ? Church::query()->find($churchId) : null;

        return view('events._attendance-drawer-church', EventAttendanceViewData::make($event, $church));
    }

    public function churchDrawerGroup(Request $request, EventYear $event): View
    {
        $churchId = (int) $request->query('attendance_church_id', 0);
        $church = $churchId > 0 ? Church::query()->find($churchId) : null;

        return view('events._attendance-drawer-church-group', EventAttendanceViewData::make($event, $church));
    }

    public function personDrawer(EventYear $event): View
    {
        return view('events._attendance-drawer-person', EventAttendanceViewData::make($event));
    }

    public function speakerDrawer(EventYear $event): View
    {
        return view('events._speaker-drawer', EventAttendanceViewData::make($event));
    }

    public function speakerEditDrawer(Request $request, EventSpeaker $eventSpeaker): View
    {
        $this->authorizeSpeakerAccess($request, $eventSpeaker);

        return view('events._speaker-drawer', EventAttendanceViewData::make($eventSpeaker->eventYear) + [
            'speaker' => $eventSpeaker->load('person'),
        ]);
    }

    public function storeSpeaker(Request $request, EventYear $event): RedirectResponse|Response
    {
        $validated = $request->validate([
            'person_id' => ['required', 'exists:people,id'],
            'status' => ['required', Rule::in(EventSpeaker::STATUSES)],
            'notes' => ['nullable', 'string'],
            'ministry_role' => ['nullable', Rule::in($this->speakerMinistryRoleKeys())],
        ]);

        $person = $this->speakerPerson($request, $validated);

        $speaker = $event->speakers()->updateOrCreate([
            'event_year_id' => $event->id,
            'person_id' => $person->id,
        ], [
            'event_id' => $event->event_id,
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
            'source' => 'manual',
        ]);
        app(PersonActivityProjection::class)->touchForSpeaker($speaker);
        app(PersonHistoryRecorder::class)->record(
            $person,
            'event_speaker_saved',
            $person->full_name.' was saved as a '.str($validated['status'])->replace('_', ' ')->title()->toString().' speaker for '.$event->display_name.'.',
            subject: $speaker,
            user: $request->user(),
        );

        if ($this->isHtmx($request)) {
            return $this->speakerUpdateResponse($event);
        }

        return redirect()->route('events.show', $event)
            ->with('status', 'Speaker added successfully.');
    }

    public function updateSpeaker(Request $request, EventSpeaker $eventSpeaker): RedirectResponse|Response|View
    {
        $this->authorizeSpeakerAccess($request, $eventSpeaker);

        $event = $eventSpeaker->eventYear;
        $previousPersonId = $eventSpeaker->person_id;
        $validated = $request->validate([
            'person_id' => [
                'required',
                'exists:people,id',
                Rule::unique('event_speakers', 'person_id')
                    ->where('event_year_id', $event->id)
                    ->ignore($eventSpeaker->id),
            ],
            'status' => ['required', Rule::in(EventSpeaker::STATUSES)],
            'notes' => ['nullable', 'string'],
            'ministry_role' => ['nullable', Rule::in($this->speakerMinistryRoleKeys())],
        ]);

        $person = $this->speakerPerson($request, $validated);

        $eventSpeaker->update([
            'event_id' => $event->event_id,
            'event_year_id' => $event->id,
            'person_id' => $person->id,
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
            'source' => 'manual',
        ]);
        app(PersonActivityProjection::class)->recalculateMany([$previousPersonId, $person->id]);
        app(PersonHistoryRecorder::class)->record(
            $person,
            'event_speaker_updated',
            $person->full_name.' speaker status was updated to '.str($validated['status'])->replace('_', ' ')->title()->toString().' for '.$event->display_name.'.',
            subject: $eventSpeaker,
            user: $request->user(),
        );

        if ($this->isHtmx($request)) {
            return $this->speakerUpdateResponse($event, closeDrawer: true);
        }

        return redirect()->route('events.show', $event)
            ->with('status', 'Speaker updated successfully.');
    }

    private function ensureNotDuplicate(EventYear $event, array $payload): void
    {
        if (! $this->isDuplicate($event, $payload)) {
            return;
        }

        throw ValidationException::withMessages([
            'person_id' => 'Attendance has already been recorded for this person or church.',
            'church_id' => 'Attendance has already been recorded for this person or church.',
        ]);
    }

    private function isDuplicate(EventYear $event, array $payload): bool
    {
        return $event->attendances()
            ->when(! empty($payload['person_id']), fn ($query) => $query->where('person_id', $payload['person_id']))
            ->when(empty($payload['person_id']) && ! empty($payload['church_id']), fn ($query) => $query->whereNull('person_id')->where('church_id', $payload['church_id']))
            ->exists();
    }

    private function attendanceSection(EventYear $event, ?Church $selectedChurch = null): View
    {
        return view('events._attendance-section', EventAttendanceViewData::make($event->fresh(), $selectedChurch));
    }

    private function attendanceTargetResponse(EventYear $event, ?Church $selectedChurch = null): Response
    {
        return response(view('events._attendance-target-response', EventAttendanceViewData::make($event->fresh(), $selectedChurch)));
    }

    private function speakersCard(EventYear $event): View
    {
        return view('events._speakers-card', EventAttendanceViewData::make($event->fresh()));
    }

    private function attendanceUpdateResponse(EventYear $event, ?Church $selectedChurch = null): Response
    {
        return response(view('events._attendance-update-response', EventAttendanceViewData::make($event->fresh(), $selectedChurch)));
    }

    private function speakerUpdateResponse(EventYear $event, bool $closeDrawer = false): Response
    {
        return response(view('events._speaker-update-response', EventAttendanceViewData::make($event->fresh()) + [
            'closeDrawer' => $closeDrawer,
        ]));
    }

    private function speakerPerson(Request $request, array $validated): Person
    {
        $person = Person::query()
            ->with('ministryProfile')
            ->visibleToUser($request->user())
            ->findOrFail($validated['person_id']);

        if (! $person->ministryProfile) {
            abort_unless($request->user()?->canAccessSegment(SegmentScope::MINISTRY), 403);

            if (blank($validated['ministry_role'] ?? null)) {
                throw ValidationException::withMessages([
                    'ministry_role' => 'Select a ministry role to create this speaker\'s ministry profile.',
                ]);
            }

            $person->ministryProfile()->create([
                'primary_role' => $validated['ministry_role'],
            ]);
        }

        $person->guestSpeakerProfile()->firstOrCreate([]);

        return $person;
    }

    private function authorizeSpeakerAccess(Request $request, EventSpeaker $eventSpeaker): void
    {
        if ($eventSpeaker->person) {
            $this->authorizePersonAccess($request, $eventSpeaker->person);
        }
    }

    private function speakerMinistryRoleKeys(): array
    {
        return array_values(array_diff(array_keys(Person::MINISTRY_ROLE_OPTIONS), ['member']));
    }

    private function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }

    private function isAttendanceTarget(Request $request): bool
    {
        return $request->headers->get('HX-Target') === 'event-attendance-section';
    }
}
