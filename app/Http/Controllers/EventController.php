<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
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
        $defaultColumns = ['name', 'type', 'target_audience', 'years_count', 'year_attendances_count'];
        $sortableColumns = $this->eventSortableColumns();
        $filters = $this->resolveFilters($request, $this->eventFilterDefaults(), $currentView);
        $selectedColumns = $this->resolveColumns($request, $availableColumns, $defaultColumns, $currentView);
        $sort = $this->resolveSort($request, $sortableColumns, 'name', 'asc', $currentView);
        $query = Event::query()->withCount(['years', 'yearAttendances']);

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
            'targetAudiences' => Event::TARGET_AUDIENCES,
            'years' => EventYear::query()
                ->distinct()
                ->orderByDesc('year')
                ->pluck('year'),
        ]);
    }

    protected function eventFilterDefaults(): array
    {
        return [
            'search' => '',
            'type' => '',
            'target_audience' => '',
            'year' => '',
            'timing' => '',
            'active' => '',
        ];
    }

    protected function eventColumns(): array
    {
        return [
            'name' => 'Name',
            'type' => 'Type',
            'target_audience' => 'Audience',
            'years_count' => 'Years',
            'year_attendances_count' => 'Attendance',
            'active' => 'Active',
            'updated_at' => 'Updated',
        ];
    }

    protected function eventSortableColumns(): array
    {
        return [
            'name' => 'name',
            'type' => 'type',
            'target_audience' => 'target_audience',
            'years_count' => 'years_count',
            'year_attendances_count' => 'year_attendances_count',
            'active' => 'active',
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
            ['name' => 'Teen events', 'url' => route('events.index', ['target_audience' => 'teens'])],
            ['name' => 'Active events', 'url' => route('events.index', ['active' => 'yes'])],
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
                        ->orWhere('target_audience', 'like', "%{$search}%")
                        ->orWhere('default_location', 'like', "%{$search}%")
                        ->orWhereHas('years', function (Builder $query) use ($search) {
                            $query->where('year', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%")
                                ->orWhere('location', 'like', "%{$search}%");
                        });
                });
            })
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters['target_audience'] !== '', fn (Builder $query) => $query->where('target_audience', $filters['target_audience']))
            ->when($filters['year'] !== '', fn (Builder $query) => $query->whereHas('years', fn (Builder $query) => $query->where('year', $filters['year'])))
            ->when($filters['timing'] === 'upcoming', fn (Builder $query) => $query->whereHas('years', fn (Builder $query) => $query->whereDate('starts_at', '>=', now()->toDateString())))
            ->when($filters['timing'] === 'past', fn (Builder $query) => $query->whereHas('years', fn (Builder $query) => $query->whereDate('starts_at', '<', now()->toDateString())))
            ->when($filters['active'] === 'yes', fn (Builder $query) => $query->where('active', true))
            ->when($filters['active'] === 'no', fn (Builder $query) => $query->where('active', false));
    }

    public function create(): View
    {
        return view('events.create', [
            'event' => new Event,
            'types' => Event::TYPES,
            'targetAudiences' => Event::TARGET_AUDIENCES,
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
            'event' => $event->load(['years.attendances.person', 'years.attendances.church']),
            'statuses' => EventAttendance::STATUSES,
            'roles' => EventAttendance::ROLES,
            'yearStatuses' => EventYear::STATUSES,
        ]);
    }

    public function edit(Event $event): View
    {
        return view('events.edit', [
            'event' => $event,
            'types' => Event::TYPES,
            'targetAudiences' => Event::TARGET_AUDIENCES,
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
            'target_audience' => ['nullable', Rule::in(Event::TARGET_AUDIENCES)],
            'default_location' => ['nullable', 'string', 'max:255'],
            'active' => ['nullable', 'boolean'],
            'source' => ['nullable', 'string', 'max:255'],
        ]) + ['active' => $request->boolean('active')];
    }
}
