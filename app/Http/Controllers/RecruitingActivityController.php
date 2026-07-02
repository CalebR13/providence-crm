<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Church;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecruitingActivityController extends Controller
{
    public const TYPES = [
        'campus_visit' => 'Campus Visit',
        'church_presentation' => 'Church Presentation',
        'info_session' => 'Info Session',
        'event' => 'Event',
        'meeting' => 'Meeting',
        'pbc_tour' => 'PBC Tour',
        'tour_stop' => 'Tour Stop',
        'call' => 'Call',
        'email' => 'Email',
        'text_sms' => 'Text Message',
        'mailing' => 'Mailing',
        'pbc_card' => 'PBC Card',
        'web_touch' => 'Web Touch',
        'activity' => 'Activity',
        'other' => 'Other',
    ];

    public function index(Request $request): View
    {
        $resource = 'activities';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->activityColumns();
        $defaultColumns = ['name', 'type', 'occurred_at', 'targets', 'source'];
        $sortableColumns = $this->activitySortableColumns();
        $filters = $this->resolveFilters($request, $this->activityFilterDefaults(), $currentView);
        $selectedColumns = $this->resolveColumns($request, $availableColumns, $defaultColumns, $currentView);
        $sort = $this->resolveSort($request, $sortableColumns, 'occurred_at', 'desc', $currentView);
        $query = Activity::query()->with('targets.target');

        return view('recruiting-activities.index', [
            'activities' => $this->applySort($this->applyIndexFilters($query, $filters), $sort, $sortableColumns)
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
            'systemViews' => $this->activitySystemViews(),
            'types' => self::TYPES,
            'selectedChurch' => $this->selectedFilterChurch($filters),
        ]);
    }

    protected function activityFilterDefaults(): array
    {
        return [
            'search' => '',
            'type' => '',
            'church_id' => '',
            'timing' => '',
            'has_targets' => '',
        ];
    }

    protected function activityColumns(): array
    {
        return [
            'name' => 'Activity',
            'type' => 'Type',
            'occurred_at' => 'Occurred',
            'targets' => 'Targets',
            'source' => 'Source',
            'updated_at' => 'Updated',
        ];
    }

    protected function activitySortableColumns(): array
    {
        return [
            'name' => 'title',
            'type' => 'type',
            'occurred_at' => 'occurred_at',
            'source' => 'source',
            'updated_at' => 'updated_at',
            'created_at' => 'created_at',
        ];
    }

    protected function activitySystemViews(): array
    {
        return [
            ['name' => 'All activities', 'url' => route('activities.index')],
            ['name' => 'Upcoming activities', 'url' => route('activities.index', ['timing' => 'upcoming'])],
            ['name' => 'Past activities', 'url' => route('activities.index', ['timing' => 'past'])],
            ['name' => 'No targets', 'url' => route('activities.index', ['has_targets' => 'no'])],
        ];
    }

    protected function selectedFilterChurch(array $filters): ?Church
    {
        $id = (int) $filters['church_id'];

        return $id > 0 ? Church::query()->find($id) : null;
    }

    protected function applyIndexFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $search = $filters['search'];

                $query->where(function (Builder $query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%")
                        ->orWhere('body', 'like', "%{$search}%")
                        ->orWhereHas('targets', function (Builder $query) use ($search) {
                            $query->where('target_type', Church::class)
                                ->whereIn('target_id', Church::query()
                                    ->select('id')
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('pastor', 'like', "%{$search}%")
                                    ->orWhere('address_city', 'like', "%{$search}%")
                                    ->orWhere('address_state', 'like', "%{$search}%"));
                        });
                });
            })
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when((int) $filters['church_id'] > 0, function (Builder $query) use ($filters) {
                $query->whereHas('targets', fn (Builder $query) => $query
                    ->where('target_type', Church::class)
                    ->where('target_id', (int) $filters['church_id']));
            })
            ->when($filters['timing'] === 'upcoming', fn (Builder $query) => $query->whereDate('occurred_at', '>=', now()->toDateString()))
            ->when($filters['timing'] === 'past', fn (Builder $query) => $query->whereDate('occurred_at', '<', now()->toDateString()))
            ->when($filters['has_targets'] === 'yes', fn (Builder $query) => $query->has('targets'))
            ->when($filters['has_targets'] === 'no', fn (Builder $query) => $query->doesntHave('targets'));
    }

    public function create(): View
    {
        return view('recruiting-activities.create', $this->createData());
    }

    public function drawerCreate(): View
    {
        return view('recruiting-activities._drawer-create', $this->createData());
    }

    protected function createData(): array
    {
        return [
            'activity' => new Activity(),
            'types' => self::TYPES,
            'selectedChurchId' => null,
        ];
    }

    public function store(Request $request): RedirectResponse|Response
    {
        try {
            $validated = $this->validatedData($request);
            $activity = Activity::create(array_merge($this->activityAttributes($validated), [
                'created_by' => $request->user()?->id,
                'source' => 'manual',
                'source_reference' => null,
                'score_weight' => null,
                'score_category' => null,
                'decays' => false,
                'decay_floor' => null,
            ]));
            $this->syncChurchTarget($activity, $validated['church_id'] ?? null);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('recruiting-activities._drawer-create', array_merge($this->createData(), [
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ])), 422);
            }

            throw $exception;
        }

        if ($this->isHtmx($request)) {
            return response('', 204)->header('HX-Redirect', route('activities.show', $activity));
        }

        return redirect()->route('activities.show', $activity)
            ->with('status', 'Recruiting activity created successfully.');
    }

    public function show(Activity $activity): View
    {
        return view('recruiting-activities.show', [
            'activity' => $activity->load('targets.target'),
        ]);
    }

    public function edit(Activity $activity): View
    {
        return view('recruiting-activities.edit', [
            'activity' => $activity->load('targets.target'),
            'types' => self::TYPES,
            'selectedChurchId' => $this->churchTargetId($activity),
        ]);
    }

    public function update(Request $request, Activity $activity): RedirectResponse
    {
        $validated = $this->validatedData($request);

        $activity->update($this->activityAttributes($validated));
        $this->syncChurchTarget($activity, $validated['church_id'] ?? null);

        return redirect()->route('activities.show', $activity)
            ->with('status', 'Recruiting activity updated successfully.');
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        $activity->delete();

        return redirect()->route('activities.index')
            ->with('status', 'Recruiting activity deleted successfully.');
    }

    protected function validatedData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:255'],
            'occurred_at' => ['required', 'date'],
            'church_id' => ['nullable', 'exists:churches,id'],
            'body' => ['nullable', 'string'],
        ]);
    }

    protected function activityAttributes(array $validated): array
    {
        return [
            'type' => $validated['type'],
            'category' => $this->categoryFor($validated['type']),
            'title' => $validated['title'],
            'body' => $validated['body'] ?? null,
            'occurred_at' => $validated['occurred_at'],
        ];
    }

    protected function syncChurchTarget(Activity $activity, ?int $churchId): void
    {
        $activity->targets()->where('target_type', Church::class)->where('role', 'church')->delete();

        if ($churchId) {
            $activity->targets()->create([
                'target_type' => Church::class,
                'target_id' => $churchId,
                'role' => 'church',
            ]);
        }
    }

    protected function churchTargetId(Activity $activity): ?int
    {
        return $activity->targets
            ->first(fn ($target) => $target->target_type === Church::class && $target->role === 'church')
            ?->target_id;
    }

    protected function categoryFor(string $type): string
    {
        return match ($type) {
            'call', 'email', 'text_sms' => 'communication',
            'meeting', 'tour_stop', 'pbc_tour', 'event', 'campus_visit', 'church_presentation', 'info_session' => 'visit',
            'mailing', 'pbc_card', 'web_touch' => 'outreach',
            default => 'activity',
        };
    }

    protected function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
