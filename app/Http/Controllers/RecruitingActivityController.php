<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\CampaignMember;
use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Services\PersonActivityProjection;
use App\Support\LocalDateTime;
use App\Support\PersonTimeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecruitingActivityController extends Controller
{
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
        $query = $this->visibleActivityQuery($request, Activity::query())->with('targets.target');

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
            'types' => $this->typeOptions(),
            'typeLabels' => $this->typeOptions(false),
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
                                    ->search($search));
                        });
                });
            })
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when((int) $filters['church_id'] > 0, function (Builder $query) use ($filters) {
                $query->whereHas('targets', fn (Builder $query) => $query
                    ->where('target_type', Church::class)
                    ->where('target_id', (int) $filters['church_id']));
            })
            ->when($filters['timing'] === 'upcoming', fn (Builder $query) => $query->where('occurred_at', '>=', LocalDateTime::startOfTodayUtc()))
            ->when($filters['timing'] === 'past', fn (Builder $query) => $query->where('occurred_at', '<', LocalDateTime::startOfTodayUtc()))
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

    public function personModalCreate(Request $request, Person $person): View
    {
        $this->authorizePersonAccess($request, $person);

        return view('people._drawer-quick-activity-modal', $this->personActivityModalData($person));
    }

    public function personModalEdit(Request $request, Person $person, Activity $activity): View|Response
    {
        $this->authorizePersonAccess($request, $person);
        $activity->load('targets.target');
        $this->ensureActivityTargetsPerson($activity, $person);
        $this->authorizeActivityVisible($request, $activity);

        if ($response = $this->authorizeManageActivity($request, $activity)) {
            return $response;
        }

        return view('people._drawer-quick-activity-modal', array_merge($this->personActivityModalData($person, $activity), [
            'isEditing' => true,
        ]));
    }

    protected function createData(): array
    {
        return [
            'activity' => new Activity,
            'types' => $this->typeOptions(),
            'groupedTypes' => $this->groupedTypeOptions(),
            'selectedPersonId' => null,
        ];
    }

    protected function personActivityModalData(Person $person, ?Activity $activity = null): array
    {
        return [
            'person' => $person,
            'activity' => $activity ?? new Activity,
            'types' => $this->typeOptions(),
            'groupedTypes' => $this->groupedTypeOptions($activity?->type),
        ];
    }

    public function store(Request $request): RedirectResponse|Response
    {
        $person = null;

        try {
            $validated = $this->validatedData($request);
            $person = Person::query()
                ->visibleToUser($request->user())
                ->findOrFail((int) $validated['person_id']);
            $activity = Activity::create(array_merge($this->activityAttributes($validated), [
                'created_by' => $request->user()?->id,
                'source' => 'manual',
                'source_reference' => null,
                'score_weight' => null,
                'score_category' => null,
                'decays' => false,
                'decay_floor' => null,
            ]));
            $person = $this->syncPersonTarget($activity, $person->id);
            $this->syncChurchTarget($activity, $person->home_church_id);
            app(PersonActivityProjection::class)->touchForActivity($activity);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                if ($this->isPersonDrawerRequest($request) && $person = $this->personFromRequest($request)) {
                    return response(view('people._drawer-quick-activity-modal', array_merge($this->personActivityModalData($person), [
                        'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                    ])), 422);
                }

                return response(view('recruiting-activities._drawer-create', array_merge($this->createData(), [
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ])), 422);
            }

            throw $exception;
        }

        if ($this->isHtmx($request)) {
            if ($this->isPersonDrawerRequest($request)) {
                $person = $person->fresh();
                $timelineItems = app(PersonTimeline::class)->itemsFor($person);

                return response()->view('people._drawer-activity-store-response', [
                    'person' => $person,
                    'recentActivityItems' => $timelineItems->whereIn('type', ['activity', 'event_status', 'speaker'])->take(6)->values(),
                ]);
            }

            return response('', 204)->header('HX-Redirect', route('activities.show', $activity));
        }

        if ($this->isPersonDrawerRequest($request)) {
            return redirect()->route('people.show', $person)
                ->with('status', 'Recruiting activity created successfully.');
        }

        return redirect()->route('activities.show', $activity)
            ->with('status', 'Recruiting activity created successfully.');
    }

    public function show(Request $request, Activity $activity): View
    {
        $this->authorizeActivityVisible($request, $activity);

        return view('recruiting-activities.show', [
            'activity' => $activity->load('targets.target'),
            'typeLabels' => $this->typeOptions(false),
        ]);
    }

    public function edit(Request $request, Activity $activity): View|Response
    {
        $this->authorizeActivityVisible($request, $activity);

        if ($response = $this->authorizeManageActivity($request, $activity)) {
            return $response;
        }

        return view('recruiting-activities.edit', [
            'activity' => $activity->load('targets.target'),
            'types' => $this->typeOptions(),
            'selectedPersonId' => $this->personTargetId($activity),
        ]);
    }

    public function update(Request $request, Activity $activity): RedirectResponse|Response
    {
        $this->authorizeActivityVisible($request, $activity);

        if ($response = $this->authorizeManageActivity($request, $activity)) {
            return $response;
        }

        $validated = $this->validatedData($request);

        $person = Person::query()
            ->visibleToUser($request->user())
            ->findOrFail($validated['person_id']);
        $previousPersonIds = $activity->targets()
            ->where('target_type', Person::class)
            ->pluck('target_id');

        if ($campaignMemberTarget = $activity->targets()->where('target_type', CampaignMember::class)->first()) {
            $campaignMember = CampaignMember::find($campaignMemberTarget->target_id);
            abort_unless($campaignMember && (int) $campaignMember->person_id === (int) $person->id, 422, 'A campaign call cannot be moved to another person.');
        }

        $activity->update($this->activityAttributes($validated));
        $this->syncPersonTarget($activity, $person->id);
        $this->syncChurchTarget($activity, $person->home_church_id);
        app(PersonActivityProjection::class)->recalculateMany($previousPersonIds->push($person->id));

        if ($this->isHtmx($request) && $this->isPersonDrawerRequest($request)) {
            return $this->activityCardResponse($person);
        }

        return redirect()->route('activities.show', $activity)
            ->with('status', 'Recruiting activity updated successfully.');
    }

    public function destroy(Request $request, Activity $activity): RedirectResponse|Response
    {
        $this->authorizeActivityVisible($request, $activity);

        if ($response = $this->authorizeManageActivity($request, $activity)) {
            return $response;
        }

        $person = $this->isHtmx($request) ? $this->personTarget($activity) : null;
        $personIds = $activity->targets()
            ->where('target_type', Person::class)
            ->pluck('target_id');

        $activity->delete();
        app(PersonActivityProjection::class)->recalculateMany($personIds);

        if ($person) {
            return $this->activityCardResponse($person);
        }

        return redirect()->route('activities.index')
            ->with('status', 'Recruiting activity deleted successfully.');
    }

    protected function validatedData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:255'],
            'occurred_at' => ['required', 'date'],
            'person_id' => ['required', 'exists:people,id'],
            'body' => ['nullable', 'string'],
        ], [], [
            'person_id' => 'person',
        ]);
    }

    protected function activityAttributes(array $validated): array
    {
        return [
            'type' => $validated['type'],
            'category' => $this->categoryFor($validated['type']),
            'title' => $validated['title'],
            'body' => $validated['body'] ?? null,
            'occurred_at' => LocalDateTime::fromInput($validated['occurred_at']),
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

    protected function syncPersonTarget(Activity $activity, int $personId): Person
    {
        $person = Person::query()->findOrFail($personId);

        $activity->targets()->where('target_type', Person::class)->delete();

        $activity->targets()->create([
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'person',
        ]);

        return $person;
    }

    protected function personFromRequest(Request $request): ?Person
    {
        $personId = (int) $request->input('person_id');

        return $personId > 0 ? Person::query()->visibleToUser($request->user())->find($personId) : null;
    }

    protected function activityCardResponse(Person $person): Response
    {
        $person = $person->fresh();
        $timelineItems = app(PersonTimeline::class)->itemsFor($person);

        return response()->view('people._drawer-activity-store-response', [
            'person' => $person,
            'recentActivityItems' => $timelineItems->whereIn('type', ['activity', 'event_status', 'speaker'])->take(6)->values(),
        ]);
    }

    protected function personTarget(Activity $activity): ?Person
    {
        $target = $activity->targets()
            ->where('target_type', Person::class)
            ->where('role', 'person')
            ->first();

        return $target ? Person::query()->find($target->target_id) : null;
    }

    protected function visibleActivityQuery(Request $request, Builder $query): Builder
    {
        $user = $request->user();

        if (! $user || $user->isSystemAdmin()) {
            return $query;
        }

        $query->whereDoesntHave('targets', function (Builder $targetQuery) use ($user): void {
            $targetQuery
                ->where('target_type', Person::class)
                ->whereNotIn('target_id', Person::query()->visibleToUser($user)->select('id'));
        });

        if (! $user->canAccessSegment('campaigns')) {
            $query->whereDoesntHave('targets', fn (Builder $targetQuery) => $targetQuery->where('target_type', CampaignMember::class));
        }

        return $query;
    }

    protected function authorizeActivityVisible(Request $request, Activity $activity): void
    {
        abort_unless($this->activityIsVisibleToUser($activity, $request->user()), 404);
    }

    protected function activityIsVisibleToUser(Activity $activity, ?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSystemAdmin()) {
            return true;
        }

        if (! $user->canAccessSegment('campaigns') && $activity->targets()->where('target_type', CampaignMember::class)->exists()) {
            return false;
        }

        return ! $activity->targets()
            ->where('target_type', Person::class)
            ->whereNotIn('target_id', Person::query()->visibleToUser($user)->select('id'))
            ->exists();
    }

    protected function ensureActivityTargetsPerson(Activity $activity, Person $person): void
    {
        abort_unless($activity->targets()
            ->where('target_type', Person::class)
            ->where('target_id', $person->id)
            ->where('role', 'person')
            ->exists(), 404);
    }

    protected function authorizeManageActivity(Request $request, Activity $activity): ?Response
    {
        if ($this->canManageAuthoredRecord($request, $activity->created_by)) {
            return null;
        }

        if ($this->isHtmx($request)) {
            return response('You can only edit or delete activities you created.', 403);
        }

        abort(403);
    }

    protected function canManageAuthoredRecord(Request $request, ?int $createdBy): bool
    {
        $user = $request->user();

        return $user && ((int) $createdBy === $user->id || $user->hasRole('system_admin'));
    }

    protected function personTargetId(Activity $activity): ?int
    {
        return $activity->targets
            ->first(fn ($target) => $target->target_type === Person::class && $target->role === 'person')
            ?->target_id;
    }

    protected function isPersonDrawerRequest(Request $request): bool
    {
        return $request->input('activity_form_context') === 'person_drawer';
    }

    protected function categoryFor(string $type): string
    {
        $activityType = ActivityType::query()->where('slug', $type)->first();

        if ($activityType) {
            return $activityType->category;
        }

        return match ($type) {
            'call', 'email', 'text_sms' => 'communication',
            'meeting', 'tour_stop', 'pbc_tour', 'event', 'campus_visit', 'church_presentation', 'info_session' => 'visit',
            'mailing', 'pbc_card', 'web_touch' => 'outreach',
            default => 'activity',
        };
    }

    protected function typeOptions(bool $activeOnly = true): array
    {
        return ActivityType::options($activeOnly);
    }

    protected function groupedTypeOptions(?string $currentType = null): array
    {
        $activityTypes = ActivityType::query()
            ->active()
            ->orderBy('category')
            ->orderBy('name')
            ->get(['slug', 'name', 'category']);

        if ($currentType && ! $activityTypes->contains('slug', $currentType)) {
            if ($currentActivityType = ActivityType::query()->where('slug', $currentType)->first(['slug', 'name', 'category'])) {
                $activityTypes->push($currentActivityType);
            }
        }

        return $activityTypes
            ->groupBy('category')
            ->map(fn ($types) => $types->map(fn (ActivityType $type) => [
                'slug' => $type->slug,
                'name' => $type->name,
            ])->values()->all())
            ->all();
    }

    protected function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
