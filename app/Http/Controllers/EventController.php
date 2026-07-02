<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\Church;
use App\Models\Person;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(): View
    {
        return view('events.index', [
            'events' => Event::query()->withCount('attendances')->orderByDesc('starts_at')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('events.create', [
            'event' => new Event(),
            'types' => Event::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = Event::create($this->validatedData($request));

        return redirect()->route('events.show', $event)
            ->with('status', 'Event created successfully.');
    }

    public function show(Event $event): View
    {
        return view('events.show', [
            'event' => $event->load(['attendances.person', 'attendances.church']),
            'churches' => Church::orderBy('name')->get(),
            'people' => Person::query()
                ->with(['homeChurch:id,name,pastor,address_city,address_state', 'recruitedChurch:id,name,pastor,address_city,address_state'])
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'home_church_id', 'recruited_church_id']),
            'statuses' => EventAttendance::STATUSES,
            'roles' => EventAttendance::ROLES,
        ]);
    }

    public function edit(Event $event): View
    {
        return view('events.edit', [
            'event' => $event,
            'types' => Event::TYPES,
        ]);
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $event->update($this->validatedData($request));

        return redirect()->route('events.show', $event)
            ->with('status', 'Event updated successfully.');
    }

    public function destroy(Event $event): RedirectResponse
    {
        $event->delete();

        return redirect()->route('events.index')
            ->with('status', 'Event deleted successfully.');
    }

    protected function validatedData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Event::TYPES)],
            'season' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
