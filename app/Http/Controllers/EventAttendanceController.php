<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\EventAttendance;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\Person;
use App\Support\EventAttendanceViewData;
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
            'person_id' => ['nullable', 'exists:people,id', 'required_without:church_id'],
            'church_id' => ['nullable', 'exists:churches,id', 'required_without:person_id'],
            'status' => ['required', Rule::in(EventAttendance::STATUSES)],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $validated['event_id'] = $event->event_id;
        $validated['event_year_id'] = $event->id;
        $validated['occurred_at'] ??= $event->starts_at;

        $this->ensureNotDuplicate($event, $validated);

        $event->attendances()->create($validated + ['source' => 'manual']);

        if ($this->isHtmx($request)) {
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

        $occurredAt = $validated['occurred_at'] ?? $event->starts_at;
        $churchId = (int) $validated['church_id'];

        if ($includeChurch) {
            $event->attendances()->updateOrCreate([
                'event_year_id' => $event->id,
                'church_id' => $churchId,
                'person_id' => null,
            ], [
                'event_id' => $event->event_id,
                'status' => $validated['status'],
                'occurred_at' => $occurredAt,
                'source' => 'manual',
            ]);
        } else {
            $event->attendances()
                ->where('church_id', $churchId)
                ->whereNull('person_id')
                ->delete();
        }

        $event->attendances()
            ->where('church_id', $churchId)
            ->whereNotNull('person_id')
            ->whereNotIn('person_id', $personIds)
            ->delete();

        foreach ($personIds as $personId) {
            $event->attendances()->updateOrCreate([
                'event_year_id' => $event->id,
                'church_id' => $churchId,
                'person_id' => $personId,
            ], [
                'event_id' => $event->event_id,
                'status' => $validated['status'],
                'occurred_at' => $occurredAt,
                'source' => 'manual',
            ]);
        }

        if ($this->isHtmx($request)) {
            return $this->attendanceUpdateResponse($event, Church::query()->find($churchId));
        }

        return redirect()->route('events.show', $event)
            ->with('status', 'Church attendance updated successfully.');
    }

    public function destroy(Request $request, EventAttendance $eventAttendance): RedirectResponse|View
    {
        $event = $eventAttendance->eventYear;
        $church = $eventAttendance->church;
        $eventAttendance->delete();

        if ($event && $this->isHtmx($request)) {
            return $this->attendanceSection($event, $church);
        }

        return $event
            ? redirect()->route('events.show', $event)->with('status', 'Attendance removed successfully.')
            : redirect()->route('events.index')->with('status', 'Attendance removed successfully.');
    }

    public function destroySpeaker(Request $request, EventSpeaker $eventSpeaker): RedirectResponse|View
    {
        $event = $eventSpeaker->eventYear;
        $eventSpeaker->delete();

        if ($event && $this->isHtmx($request)) {
            return $this->attendanceSection($event);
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

    public function storeSpeaker(Request $request, EventYear $event): RedirectResponse|Response
    {
        $validated = $request->validate([
            'person_id' => ['required', 'exists:people,id'],
            'status' => ['required', Rule::in(EventSpeaker::STATUSES)],
            'notes' => ['nullable', 'string'],
        ]);

        $person = Person::query()
            ->whereKey($validated['person_id'])
            ->whereHas('ministryProfile')
            ->firstOrFail();

        $person->guestSpeakerProfile()->firstOrCreate([]);

        $event->speakers()->updateOrCreate([
            'event_year_id' => $event->id,
            'person_id' => $person->id,
        ], [
            'event_id' => $event->event_id,
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
            'source' => 'manual',
        ]);

        if ($this->isHtmx($request)) {
            return $this->attendanceUpdateResponse($event);
        }

        return redirect()->route('events.show', $event)
            ->with('status', 'Speaker added successfully.');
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

    private function attendanceUpdateResponse(EventYear $event, ?Church $selectedChurch = null): Response
    {
        return response(view('events._attendance-update-response', EventAttendanceViewData::make($event->fresh(), $selectedChurch)));
    }

    private function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
