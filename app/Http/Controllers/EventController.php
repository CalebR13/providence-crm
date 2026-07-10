<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Event;
use App\Models\EventYear;
use App\Models\SegmentScope;
use App\Support\EventAttendanceViewData;
use App\Support\LocalDateTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        $resource = 'events';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $canViewGuestSpeakers = (bool) $request->user()?->canAccessSegment(SegmentScope::GUEST_SPEAKERS);
        $availableColumns = $this->eventColumns();
        $defaultColumns = ['name', 'year', 'starts_at', 'status', 'speakers', 'registered_count', 'attended_count'];

        if (! $canViewGuestSpeakers) {
            unset($availableColumns['speakers']);
            $defaultColumns = array_values(array_diff($defaultColumns, ['speakers']));
        }

        $sortableColumns = $this->eventSortableColumns();
        $filters = $this->resolveFilters($request, $this->eventFilterDefaults(), $currentView);
        $selectedColumns = $this->resolveColumns($request, $availableColumns, $defaultColumns, $currentView);
        $sort = $this->resolveSort($request, $sortableColumns, 'starts_at', 'desc', $currentView);
        $query = EventYear::query()
            ->select('event_years.*')
            ->with('event')
            ->when($canViewGuestSpeakers, fn (Builder $query) => $query->with(['speakers' => fn ($query) => $query
                ->whereNotIn('status', ['declined', 'cancelled'])
                ->with('person')
                ->orderBy('status')]))
            ->withCount([
                'attendances',
            ])
            ->selectSub(function ($query): void {
                $query->from('event_attendances')
                    ->selectRaw('count(distinct person_id)')
                    ->whereColumn('event_attendances.event_year_id', 'event_years.id')
                    ->where('status', 'registered')
                    ->whereNotNull('person_id');
            }, 'registered_count')
            ->selectSub(function ($query): void {
                $query->from('event_attendances')
                    ->selectRaw('count(distinct person_id)')
                    ->whereColumn('event_attendances.event_year_id', 'event_years.id')
                    ->where('status', 'attended')
                    ->whereNotNull('person_id');
            }, 'attended_count')
            ->selectSub(function ($query): void {
                $query->from('event_attendances')
                    ->selectRaw('count(distinct church_id)')
                    ->whereColumn('event_attendances.event_year_id', 'event_years.id')
                    ->whereNotNull('church_id');
            }, 'churches_count');

        return view('events.index', [
            'eventYears' => $this->applySort($this->applyIndexFilters($query, $filters), $sort, $sortableColumns)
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
            'years' => EventYear::query()->distinct()->orderByDesc('year')->pluck('year'),
            'statuses' => EventYear::STATUSES,
            'canViewGuestSpeakers' => $canViewGuestSpeakers,
        ]);
    }

    protected function eventFilterDefaults(): array
    {
        return [
            'search' => '',
            'type' => '',
            'target_audience' => '',
            'year' => '',
            'status' => '',
            'timing' => '',
        ];
    }

    protected function eventColumns(): array
    {
        return [
            'name' => 'Event',
            'year' => 'Year',
            'starts_at' => 'Starts',
            'ends_at' => 'Ends',
            'status' => 'Status',
            'target_audience' => 'Audience',
            'location' => 'Location',
            'speakers' => 'Speakers',
            'registered_count' => 'Registered',
            'attended_count' => 'Attended',
            'churches_count' => 'Churches',
            'updated_at' => 'Updated',
        ];
    }

    protected function eventSortableColumns(): array
    {
        return [
            'year' => 'year',
            'starts_at' => 'starts_at',
            'ends_at' => 'ends_at',
            'status' => 'status',
            'location' => 'location',
            'registered_count' => 'registered_count',
            'attended_count' => 'attended_count',
            'churches_count' => 'churches_count',
            'updated_at' => 'updated_at',
            'created_at' => 'created_at',
        ];
    }

    protected function eventSystemViews(): array
    {
        return [
            ['name' => 'All occurrences', 'url' => route('events.index')],
            ['name' => 'Upcoming', 'url' => route('events.index', ['timing' => 'upcoming'])],
            ['name' => 'Past', 'url' => route('events.index', ['timing' => 'past'])],
            ['name' => 'Open registration', 'url' => route('events.index', ['status' => 'open'])],
            ['name' => 'Teen events', 'url' => route('events.index', ['target_audience' => 'teens'])],
        ];
    }

    protected function applyIndexFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $search = $filters['search'];

                $query->where(function (Builder $query) use ($search) {
                    $query->where('event_years.name', 'like', "%{$search}%")
                        ->orWhere('event_years.year', 'like', "%{$search}%")
                        ->orWhere('event_years.location', 'like', "%{$search}%")
                        ->orWhereHas('event', function (Builder $query) use ($search) {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('type', 'like', "%{$search}%")
                                ->orWhere('target_audience', 'like', "%{$search}%");
                        });
                });
            })
            ->when($filters['type'] !== '', fn (Builder $query) => $query->whereHas('event', fn (Builder $query) => $query->where('type', $filters['type'])))
            ->when($filters['target_audience'] !== '', fn (Builder $query) => $query->whereHas('event', fn (Builder $query) => $query->where('target_audience', $filters['target_audience'])))
            ->when($filters['year'] !== '', fn (Builder $query) => $query->where('year', $filters['year']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['timing'] === 'upcoming', fn (Builder $query) => $query->whereDate('starts_at', '>=', LocalDateTime::todayDateString()))
            ->when($filters['timing'] === 'past', fn (Builder $query) => $query->whereDate('starts_at', '<', LocalDateTime::todayDateString()));
    }

    public function create(): View
    {
        return view('events.create', $this->createData());
    }

    public function drawerCreate(): View
    {
        return view('events._drawer-create', $this->createData());
    }

    protected function createData(): array
    {
        return [
            'eventYear' => new EventYear,
            'events' => Event::query()->where('active', true)->orderBy('name')->get(),
            'statuses' => EventYear::STATUSES,
        ];
    }

    protected function editData(EventYear $eventYear): array
    {
        return [
            'eventYear' => $eventYear->load('event'),
            'events' => Event::query()
                ->where(function (Builder $query) use ($eventYear): void {
                    $query->where('active', true)
                        ->orWhere('id', $eventYear->event_id);
                })
                ->orderBy('name')
                ->get(),
            'statuses' => EventYear::STATUSES,
        ];
    }

    public function store(Request $request): RedirectResponse|Response
    {
        try {
            $eventYear = EventYear::create($this->validatedData($request));
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('events._drawer-create', array_merge($this->createData(), [
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ])), 422);
            }

            throw $exception;
        }

        if ($this->isHtmx($request)) {
            return response('', 204)->header('HX-Redirect', route('events.show', $eventYear));
        }

        return redirect()->route('events.show', $eventYear)
            ->with('status', 'Event occurrence created successfully.');
    }

    public function show(Request $request, EventYear $event): View
    {
        $selectedChurchId = (int) $request->query('attendance_church_id', 0);
        $selectedChurch = $selectedChurchId > 0 ? Church::query()->find($selectedChurchId) : null;

        return view('events.show', EventAttendanceViewData::make($event, $selectedChurch));
    }

    public function drawerEdit(EventYear $event): View
    {
        return view('events._drawer-edit', $this->editData($event));
    }

    public function update(Request $request, EventYear $event): RedirectResponse|Response|View
    {
        try {
            $event->update($this->validatedData($request, $event));
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('events._drawer-edit', array_merge($this->editData($event), [
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ])), 422);
            }

            throw $exception;
        }

        if ($this->isHtmx($request)) {
            return response('', 204)->header('HX-Redirect', route('events.show', $event));
        }

        return redirect()->route('events.show', $event)
            ->with('status', 'Event occurrence updated successfully.');
    }

    public function destroy(EventYear $event): RedirectResponse
    {
        if ($event->attendances()->exists()) {
            return redirect()->route('events.show', $event)
                ->with('status', 'Event occurrences with attendance cannot be deleted.');
        }

        $event->delete();

        return redirect()->route('events.index')
            ->with('status', 'Event occurrence deleted successfully.');
    }

    protected function validatedData(Request $request, ?EventYear $eventYear = null): array
    {
        $eventId = $request->input('event_id');
        $uniqueYear = Rule::unique('event_years')->where('event_id', $eventId);

        if ($eventYear) {
            $uniqueYear->ignore($eventYear->id);
        }

        $validated = $request->validate([
            'event_id' => ['required', 'exists:events,id'],
            'year' => ['required', 'integer', 'min:1900', 'max:2100', $uniqueYear],
            'name' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(EventYear::STATUSES)],
            'source' => ['nullable', 'string', 'max:255'],
        ]);

        $validated['source'] ??= 'manual';
        $validated['starts_at'] = LocalDateTime::fromDateInput($validated['starts_at'] ?? null);
        $validated['ends_at'] = LocalDateTime::fromDateInput($validated['ends_at'] ?? null);

        return $validated;
    }

    private function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
