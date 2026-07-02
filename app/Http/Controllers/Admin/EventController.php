<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'active' => ['nullable', Rule::in(['', 'yes', 'no'])],
            'sort' => ['nullable', Rule::in(['name', 'years', 'attendance', 'updated'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $search = trim($filters['search'] ?? '');
        $active = $filters['active'] ?? '';
        $sort = $filters['sort'] ?? 'name';
        $direction = $filters['direction'] ?? 'asc';

        $events = Event::query()
            ->withCount(['years', 'yearAttendances'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%")
                        ->orWhere('target_audience', 'like', "%{$search}%")
                        ->orWhere('default_location', 'like', "%{$search}%");
                });
            })
            ->when($active === 'yes', fn ($query) => $query->where('active', true))
            ->when($active === 'no', fn ($query) => $query->where('active', false))
            ->when($sort === 'years', fn ($query) => $query->orderBy('years_count', $direction), fn ($query) => $query
                ->when($sort === 'attendance', fn ($query) => $query->orderBy('year_attendances_count', $direction), fn ($query) => $query
                    ->when($sort === 'updated', fn ($query) => $query->orderBy('updated_at', $direction), fn ($query) => $query->orderBy('name', $direction))))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        return view('admin.settings.events.index', [
            'events' => $events,
            'filters' => [
                'search' => $search,
                'active' => $active,
            ],
            'sort' => $sort,
            'direction' => $direction,
            'types' => Event::TYPES,
            'targetAudiences' => Event::TARGET_AUDIENCES,
        ]);
    }

    public function store(Request $request): RedirectResponse|View
    {
        $event = Event::create($this->validatedData($request));

        if ($this->isHtmx($request)) {
            return $this->eventRow($event);
        }

        return back()->with('status', 'Event created.');
    }

    public function update(Request $request, Event $event): RedirectResponse|View
    {
        $event->update($this->validatedData($request));

        if ($this->isHtmx($request)) {
            return $this->eventRow($event);
        }

        return back()->with('status', 'Event updated.');
    }

    public function updateStatus(Request $request, Event $event): RedirectResponse|View
    {
        $validated = $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        $event->update(['active' => (bool) $validated['active']]);

        if ($this->isHtmx($request)) {
            return $this->eventRow($event);
        }

        return back()->with('status', 'Event updated.');
    }

    public function row(Event $event): View
    {
        return $this->eventRow($event);
    }

    public function editRow(Event $event): View
    {
        return $this->eventRow($event, true);
    }

    public function destroy(Event $event): RedirectResponse
    {
        if ($event->years()->exists() || DB::table('event_attendances')->where('event_id', $event->id)->exists()) {
            return back()->withErrors(['event' => 'Events can only be deleted when no years or attendance records are using them.']);
        }

        $event->delete();

        return back()->with('status', 'Event deleted.');
    }

    private function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Event::TYPES)],
            'target_audience' => ['nullable', Rule::in(Event::TARGET_AUDIENCES)],
            'default_location' => ['nullable', 'string', 'max:255'],
            'active' => ['nullable', 'boolean'],
            'source' => ['nullable', 'string', 'max:255'],
        ]);

        return $validated + ['active' => $request->boolean('active'), 'source' => $validated['source'] ?? 'manual'];
    }

    private function eventRow(Event $event, bool $editing = false): View
    {
        return view('admin.settings.events._row', [
            'event' => $event->loadCount(['years', 'yearAttendances']),
            'editing' => $editing,
            'types' => Event::TYPES,
            'targetAudiences' => Event::TARGET_AUDIENCES,
        ]);
    }

    private function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
