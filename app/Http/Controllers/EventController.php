<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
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
        $availableColumns = $this->eventColumns();
        $defaultColumns = ['name', 'year', 'starts_at', 'status', 'registered_count', 'attended_count'];
        $sortableColumns = $this->eventSortableColumns();
        $filters = $this->resolveFilters($request, $this->eventFilterDefaults(), $currentView);
        $selectedColumns = $this->resolveColumns($request, $availableColumns, $defaultColumns, $currentView);
        $sort = $this->resolveSort($request, $sortableColumns, 'starts_at', 'desc', $currentView);
        $query = EventYear::query()
            ->with('event')
            ->withCount([
                'attendances',
                'attendances as registered_count' => fn (Builder $query) => $query->where('status', 'registered'),
                'attendances as attended_count' => fn (Builder $query) => $query->where('status', 'attended'),
            ])
            ->select('event_years.*')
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
            ->when($filters['timing'] === 'upcoming', fn (Builder $query) => $query->whereDate('starts_at', '>=', now()->toDateString()))
            ->when($filters['timing'] === 'past', fn (Builder $query) => $query->whereDate('starts_at', '<', now()->toDateString()));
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

    public function show(EventYear $event): View
    {
        return view('events.show', [
            'eventYear' => $event->load(['event', 'attendances.person', 'attendances.church']),
            'statuses' => EventAttendance::STATUSES,
            'roles' => EventAttendance::ROLES,
        ]);
    }

    public function field(EventYear $event, string $field): View
    {
        $this->ensureEditableField($field);

        return $this->fieldView($event->load('event'), $field);
    }

    public function editField(EventYear $event, string $field): View
    {
        $this->ensureEditableField($field);

        return view('events._field-edit', [
            'eventYear' => $event->load('event'),
            'field' => $field,
            'label' => $this->fieldLabels()[$field],
            'statuses' => EventYear::STATUSES,
        ]);
    }

    public function update(Request $request, EventYear $event): RedirectResponse|Response|View
    {
        $field = $request->input('field');
        $this->ensureEditableField($field);

        try {
            $event->update($this->validatedFieldData($request, $event, $field));
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('events._field-edit', [
                    'eventYear' => $event->load('event'),
                    'field' => $field,
                    'label' => $this->fieldLabels()[$field],
                    'statuses' => EventYear::STATUSES,
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ]), 422);
            }

            throw $exception;
        }

        if ($this->isHtmx($request)) {
            return $this->fieldView($event->refresh()->load('event'), $field);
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

    protected function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'event_id' => ['required', 'exists:events,id'],
            'year' => ['required', 'integer', 'min:1900', 'max:2100', Rule::unique('event_years')->where('event_id', $request->input('event_id'))],
            'name' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(EventYear::STATUSES)],
            'source' => ['nullable', 'string', 'max:255'],
        ]);

        $validated['source'] ??= 'manual';

        return $validated;
    }

    protected function validatedFieldData(Request $request, EventYear $event, string $field): array
    {
        $startsAtRules = ['nullable', 'date'];
        $endsAtRules = ['nullable', 'date'];

        if ($event->ends_at) {
            $startsAtRules[] = 'before_or_equal:'.$event->ends_at->toDateTimeString();
        }

        if ($request->filled('starts_at') || $event->starts_at) {
            $endsAtRules[] = 'after_or_equal:'.($request->input('starts_at') ?: $event->starts_at->toDateTimeString());
        }

        $rules = [
            'name' => ['nullable', 'string', 'max:255'],
            'year' => [
                'required',
                'integer',
                'min:1900',
                'max:2100',
                Rule::unique('event_years')
                    ->where('event_id', $event->event_id)
                    ->ignore($event->id),
            ],
            'status' => ['required', Rule::in(EventYear::STATUSES)],
            'starts_at' => $startsAtRules,
            'ends_at' => $endsAtRules,
            'location' => ['nullable', 'string', 'max:255'],
        ];

        return $request->validate([
            $field => array_values(array_filter($rules[$field])),
        ]);
    }

    protected function fieldView(EventYear $eventYear, string $field): View
    {
        return view('events._field', [
            'eventYear' => $eventYear,
            'field' => $field,
            'label' => $this->fieldLabels()[$field],
        ]);
    }

    protected function ensureEditableField(?string $field): void
    {
        abort_unless(is_string($field) && array_key_exists($field, $this->fieldLabels()), 404);
    }

    protected function fieldLabels(): array
    {
        return [
            'name' => 'Display Name',
            'year' => 'Year',
            'status' => 'Status',
            'starts_at' => 'Starts',
            'ends_at' => 'Ends',
            'location' => 'Location',
        ];
    }

    private function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
