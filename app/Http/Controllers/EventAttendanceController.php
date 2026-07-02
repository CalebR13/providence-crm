<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventAttendance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EventAttendanceController extends Controller
{
    public function store(Request $request, Event $event): RedirectResponse
    {
        $validated = $request->validate([
            'person_id' => ['nullable', 'exists:people,id', 'required_without:church_id'],
            'church_id' => ['nullable', 'exists:churches,id', 'required_without:person_id'],
            'status' => ['required', Rule::in(EventAttendance::STATUSES)],
            'role' => ['required', Rule::in(EventAttendance::ROLES)],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $event->attendances()->create($validated + ['source' => 'manual']);

        return redirect()->route('events.show', $event)
            ->with('status', 'Attendance added successfully.');
    }

    public function destroy(EventAttendance $eventAttendance): RedirectResponse
    {
        $event = $eventAttendance->event;
        $eventAttendance->delete();

        return redirect()->route('events.show', $event)
            ->with('status', 'Attendance removed successfully.');
    }
}
