<?php

namespace App\Http\Controllers;

use App\Models\EventAttendance;
use App\Models\EventYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EventAttendanceController extends Controller
{
    public function store(Request $request, EventYear $event): RedirectResponse
    {
        $validated = $request->validate([
            'person_id' => ['nullable', 'exists:people,id', 'required_without:church_id'],
            'church_id' => ['nullable', 'exists:churches,id', 'required_without:person_id'],
            'status' => ['required', Rule::in(EventAttendance::STATUSES)],
            'role' => ['required', Rule::in(EventAttendance::ROLES)],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $validated['event_id'] = $event->event_id;
        $validated['event_year_id'] = $event->id;
        $validated['occurred_at'] ??= $event->starts_at;

        $event->attendances()->create($validated + ['source' => 'manual']);

        return redirect()->route('events.show', $event)
            ->with('status', 'Attendance added successfully.');
    }

    public function destroy(EventAttendance $eventAttendance): RedirectResponse
    {
        $event = $eventAttendance->eventYear;
        $eventAttendance->delete();

        return $event
            ? redirect()->route('events.show', $event)->with('status', 'Attendance removed successfully.')
            : redirect()->route('events.index')->with('status', 'Attendance removed successfully.');
    }
}
