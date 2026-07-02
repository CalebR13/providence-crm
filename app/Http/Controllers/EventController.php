<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventAttendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        $resource = 'events';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->eventColumns();
        $defaultColumns = ['name', 'type', 'starts_at', 'location', 'attendances_count'];
        $sortableColumns = $this->eventSortableColumns();
        $filters = $this->resolveFilters($request, $this->eventFilterDefaults(), $currentView);
        $selectedColumns = $this->resolveColumns($request, $availableColumns, $defaultColumns, $currentView);
        $sort = $this->resolveSort($request, $sortableColumns, 'starts_at', 'desc', $currentView);
        $query = Event::query()->withCount('attendances');

        return view('events.index', [
            'events' => $this->applySort($this->applyIndexFilters($query, $filters), $sort, $sortableColumns)
                ->paginate($perPage)
                ->withQueryString(),
            'filters' => $filters,
            'perPage' => $perPage,
            'perPageOptions' => [50, 100, 200],
            'perPageCookieName' => $this->tablePerPageCookieName($request),
            'preferenceCookieScope' => $this->tablePreferenceCookieScope($request),
            'resource' => $resource,
            'availableColumns' => $availableColumns,
            'selectedColumns' => $selectedColumns,
            'sortableColumns' => $sortableColumns,
            'sort' => $sort,
            'density' => $this->resolveTableDensity($request, $resource),
            'densityCookieName' => $this->tableDensityCookieName($request, $resource),
            'savedViews' => $this->savedViewsFor($request, $resource),
            'currentView' => $currentView,
            'systemViews' => $this->eventSystemViews(),
            'types' => Event::TYPES,
            'seasons' => Event::query()
                ->whereNotNull('season')
                ->where('season', '!=', '')
                ->distinct()
                ->orderBy('season')
                ->pluck('season'),
        ]);
    }

    protected function eventFilterDefaults(): array
    {
        return [
            'search' => '',
            'type' => '',
            'season' => '',
            'timing' => '',
            'has_location' => '',
        ];
    }

    protected function eventColumns(): array
    {
        return [
            'name' => 'Name',
            'type' => 'Type',
            'starts_at' => 'Starts',
            'season' => 'Season',
            'location' => 'Location',
            'attendances_count' => 'Attendance',
            'updated_at' => 'Updated',
        ];
    }

    protected function eventSortableColumns(): array
    {
        return [
            'name' => 'name',
            'type' => 'type',
            'starts_at' => 'starts_at',
            'season' => 'season',
            'location' => 'location',
            'attendances_count' => 'attendances_count',
            'updated_at' => 'updated_at',
            'created_at' => 'created_at',
        ];
    }

    protected function eventSystemViews(): array
    {
        return [
            ['name' => 'All events', 'url' => route('events.index')],
            ['name' => 'Upcoming events', 'url' => route('events.index', ['timing' => 'upcoming'])],
            ['name' => 'Past events', 'url' => route('events.index', ['timing' => 'past'])],
            ['name' => 'Missing location', 'url' => route('events.index', ['has_location' => 'no'])],
        ];
    }

    protected function applyIndexFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $search = $filters['search'];

                $query->where(function (Builder $query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%")
                        ->orWhere('season', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%");
                });
            })
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters['season'] !== '', fn (Builder $query) => $query->where('season', $filters['season']))
            ->when($filters['timing'] === 'upcoming', fn (Builder $query) => $query->whereDate('starts_at', '>=', now()->toDateString()))
            ->when($filters['timing'] === 'past', fn (Builder $query) => $query->whereDate('starts_at', '<', now()->toDateString()))
            ->when($filters['has_location'] === 'yes', fn (Builder $query) => $query->whereNotNull('location')->where('location', '!=', ''))
            ->when($filters['has_location'] === 'no', fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('location')->orWhere('location', '')));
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
