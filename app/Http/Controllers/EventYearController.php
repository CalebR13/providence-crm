<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EventYearController extends Controller
{
    public function store(Request $request, Event $event): RedirectResponse
    {
        $event->years()->create($this->validatedData($request, $event));

        return redirect()->route('events.show', $event)
            ->with('status', 'Event year added successfully.');
    }

    public function destroy(EventYear $eventYear): RedirectResponse
    {
        $event = $eventYear->event;

        if ($eventYear->attendances()->exists()) {
            return redirect()->route('events.show', $event)
                ->with('status', 'Event years with attendance cannot be removed.');
        }

        $eventYear->delete();

        return redirect()->route('events.show', $event)
            ->with('status', 'Event year removed successfully.');
    }

    protected function validatedData(Request $request, Event $event): array
    {
        return $request->validate([
            'year' => ['required', 'integer', 'min:1900', 'max:2100', Rule::unique('event_years')->where('event_id', $event->id)],
            'name' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(EventYear::STATUSES)],
            'source' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
