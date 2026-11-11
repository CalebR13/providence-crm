<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Church;
use App\Models\EmailBroadcast;
use App\Models\Person;
use App\Models\RecruitingProfile;
use App\Models\Tag;
use App\Models\User;
use App\Services\CampaignEnrollmentService;
use App\Support\PersonPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RecruitingController extends Controller
{
    protected const UNASSIGNED_RECRUITER_FILTER = '__unassigned';

    protected const MISSING_STAGE_FILTER = '__missing_stage';

    protected const OLDER_HS_GRAD_YEAR_CUTOFF = 2019;

    protected const HS_GRAD_YEAR_GROUP_OLDER = 'older';

    protected const HS_GRAD_YEAR_GROUP_MISSING = 'missing';

    public function index(Request $request): View
    {
        $data = $this->tableState($request);
        $currentUserId = $request->user()->id;

        $baseQuery = Person::query()
            ->activeRecruiting();

        $overview = $this->recruitingOverview($currentUserId);

        $relations = [
            'homeChurch',
            'personRoles',
            'recruitingProfile.recruiter',
            'recruitingProfile.tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status'),
            'tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status'),
        ];

        if (in_array('profiles', $data['selectedColumns'], true)) {
            $relations[] = 'academicProfile';
            $relations[] = 'ministryProfile';
        }

        if (array_intersect(['home_church', 'senior_pastor'], $data['selectedColumns'])) {
            $relations[] = 'homeChurch.seniorPastor:id,first_name,last_name,email,phone,mobile_phone,home_phone,preferred_phone_type';
        }

        $people = $this->applySort($this->applyFilters((clone $baseQuery), $data['filters']), $data['sort'], $data['sortableColumns'])
            ->with($relations)
            ->paginate($data['perPage'])
            ->withQueryString();
        $this->loadActivitySummaryData($people->getCollection());

        return view('recruiting.index', array_merge($data, $this->filterOptions(), $this->campaignEnrollmentOptions($request), [
            'pipeline' => $overview['pipeline'],
            'people' => $people,
            'stats' => $overview['stats'],
        ]));
    }

    public function filters(Request $request): View
    {
        return view('recruiting._filters-drawer', array_merge($this->tableState($request), $this->filterOptions()));
    }

    public function churchOptions(Request $request): View
    {
        $filters = $this->resolveRecruitingFilters($request);

        return view('recruiting._church-filter-options', [
            'churches' => $this->activeRecruitingChurchOptions(),
            'selectedChurchIds' => collect($filters['home_church_ids'])->map(fn (mixed $id) => (string) $id),
            'churchStatus' => $filters['church_status'],
        ]);
    }

    public function bulkEmails(Request $request): JsonResponse
    {
        $filters = $this->resolveRecruitingFilters($request);
        $excludedIds = $this->selectedIds($request, 'exclude_ids');

        $emails = $this->applyFilters(Person::query()->activeRecruiting(), $filters)
            ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()))
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('email')
            ->pluck('email')
            ->filter(fn (?string $email) => filled($email) && str_contains($email, '@'))
            ->unique()
            ->values();

        return response()->json([
            'count' => $emails->count(),
            'emails' => $emails,
        ]);
    }

    public function bulkExport(Request $request)
    {
        $filters = $this->resolveRecruitingFilters($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $exportColumns = $this->resolveExportColumns($request, $this->recruitingExportColumns(), ['name', 'stage', 'recruiter', 'home_church', 'age', 'hs_grad_year', 'origin', 'majors', 'recruiting_tags', 'phone', 'email', 'last_communication']);
        $homeChurchRelations = ['homeChurch'];

        if (array_key_exists('senior_pastor', $exportColumns)) {
            $homeChurchRelations[] = 'homeChurch.seniorPastor:id,first_name,last_name,email,phone,mobile_phone,home_phone,preferred_phone_type';
        }

        $query = $this->withActivitySummaryData(Person::query())
            ->activeRecruiting()
            ->with(array_merge($homeChurchRelations, ['recruitingProfile.recruiter', 'recruitingProfile.recruitedChurch', 'recruitingProfile.tags' => fn ($query) => $query->active(), 'externalReferences', 'tags' => fn ($query) => $query->active()]));

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            $query->whereKey($ids->all());
        }

        return $this->streamCsvExport(
            $query,
            $exportColumns,
            'recruiting-export-'.now()->format('Y-m-d-His').'.csv',
            fn (Builder $query) => $query->orderBy('last_name')->orderBy('first_name')
        );
    }

    public function bulkBroadcast(Request $request): RedirectResponse
    {
        $filters = $this->resolveRecruitingFilters($request);
        $query = $this->bulkSelectionQuery(
            $request,
            Person::query()->activeRecruiting(),
            fn (Builder $query) => $this->applyFilters($query, $filters),
        );

        return $this->startBroadcast($request, EmailBroadcast::SOURCE_RECRUITING, $this->bulkBroadcastSummary($request), $query);
    }

    public function bulkApplyTag(Request $request): RedirectResponse
    {
        $filters = $this->resolveRecruitingFilters($request);
        $validated = $this->validateBulkApplyTagRequest($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->activeRecruiting();

        if ($validated['selection_mode'] === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            if ($ids->isEmpty()) {
                return back()->withErrors(['selection' => 'Select at least one recruit.']);
            }

            $query->whereKey($ids->all());
        }

        $tag = Tag::query()->active()->forScope(Tag::SCOPE_RECRUITING)->findOrFail((int) $validated['bulk_tag_id']);
        $updated = $this->applyBulkTagToProfiles($query, $tag, RecruitingProfile::class, $request->user());

        return back()->with('status', $this->bulkApplyTagStatus($tag, $updated));
    }

    public function bulkCampaign(Request $request, CampaignEnrollmentService $service): RedirectResponse
    {
        $filters = $this->resolveRecruitingFilters($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->activeRecruiting();

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            abort_if($ids->isEmpty(), 422, 'Select at least one recruit.');
            $query->whereKey($ids->all());
        }

        return $this->enrollPeopleInCampaign($request, $query, $service);
    }

    public function bulkRecruiter(Request $request): RedirectResponse
    {
        $filters = $this->resolveRecruitingFilters($request);

        $validated = $request->validate([
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'bulk_recruiter_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! filled($value)) {
                        return;
                    }

                    if (! $this->activeRecruiterExists($value)) {
                        $fail('The selected recruiter must be an active Recruiting user.');
                    }
                },
            ],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'],
            'exclude_ids.*' => ['integer'],
        ]);

        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->activeRecruiting();

        if ($validated['selection_mode'] === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            if ($ids->isEmpty()) {
                return back()->withErrors(['selection' => 'Select at least one recruit.']);
            }

            $query->whereKey($ids->all());
        }

        $recruiterId = filled($validated['bulk_recruiter_id'] ?? null) ? (int) $validated['bulk_recruiter_id'] : null;
        $personIds = $query->pluck('people.id')->map(fn (mixed $id) => (int) $id)->all();
        $updated = count($personIds);

        if ($personIds !== []) {
            RecruitingProfile::query()
                ->whereIn('person_id', $personIds)
                ->update(['recruiter_id' => $recruiterId]);
        }

        return back()->with('status', ($recruiterId ? 'Recruiter assigned' : 'Recruiter cleared').' for '.number_format($updated).' recruits.');
    }

    public function bulkStage(Request $request): RedirectResponse
    {
        $filters = $this->resolveRecruitingFilters($request);

        $validated = $request->validate([
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'bulk_stage' => ['required', Rule::in(Person::INTEREST_LEVELS)],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'],
            'exclude_ids.*' => ['integer'],
        ]);

        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->activeRecruiting();

        if ($validated['selection_mode'] === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            if ($ids->isEmpty()) {
                return back()->withErrors(['selection' => 'Select at least one recruit.']);
            }

            $query->whereKey($ids->all());
        }

        $personIds = $query->pluck('people.id')->map(fn (mixed $id) => (int) $id)->all();
        $updated = count($personIds);
        $stage = Person::stageFromInterestLevel($validated['bulk_stage']);

        if ($personIds !== []) {
            RecruitingProfile::query()
                ->active()
                ->whereIn('person_id', $personIds)
                ->update(['engagement_stage' => $stage]);
        }

        return back()->with('status', 'Changed stage to '.$validated['bulk_stage'].' for '.number_format($updated).' recruits.');
    }

    public function bulkDeactivate(Request $request): RedirectResponse
    {
        $filters = $this->resolveRecruitingFilters($request);

        $validated = $request->validate([
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'inactive_reason' => ['required', Rule::in(array_keys(RecruitingProfile::INACTIVE_REASONS))],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'],
            'exclude_ids.*' => ['integer'],
        ]);

        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->activeRecruiting();

        if ($validated['selection_mode'] === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            if ($ids->isEmpty()) {
                return back()->withErrors(['selection' => 'Select at least one recruit.']);
            }

            $query->whereKey($ids->all());
        }

        $personIds = $query->pluck('people.id')->map(fn (mixed $id) => (int) $id)->all();
        $updated = count($personIds);

        if ($personIds !== []) {
            $profileQuery = RecruitingProfile::query()
                ->active()
                ->whereIn('person_id', $personIds);

            if ($validated['inactive_reason'] === RecruitingProfile::DELETE_PROFILE_REASON) {
                $profileQuery->delete();
            } else {
                $profileQuery->update([
                    'inactive_at' => now(),
                    'inactive_reason' => $validated['inactive_reason'],
                ]);
            }

            Person::query()
                ->with(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations'])
                ->whereKey($personIds)
                ->chunkById(200, fn ($people) => $people->each(fn (Person $person) => $person->syncRoles($person->derivedRoles())));
        }

        if ($validated['inactive_reason'] === RecruitingProfile::DELETE_PROFILE_REASON) {
            return back()->with('status', 'Deleted '.number_format($updated).' recruiting profiles.');
        }

        return back()->with('status', 'Deactivated '.number_format($updated).' recruits.');
    }

    protected function tableState(Request $request): array
    {
        $resource = 'recruiting';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->recruitingColumns();
        $defaultColumns = $this->defaultRecruitingColumns();
        $sortableColumns = $this->recruitingSortableColumns();
        $filters = $this->resolveRecruitingFilters($request, $currentView);
        $selectedColumns = $this->resolveRecruitingColumns($request, $availableColumns, $defaultColumns, $currentView);
        $sort = $this->resolveRecruitingSort($request, $sortableColumns, $currentView);

        return [
            'filters' => $filters,
            'perPage' => $perPage,
            'perPageOptions' => [50, 100, 200],
            'perPageCookieName' => $this->tablePerPageCookieName($request),
            'preferenceCookieScope' => $this->tablePreferenceCookieScope($request),
            'resource' => $resource,
            'availableColumns' => $availableColumns,
            'selectedColumns' => $selectedColumns,
            'exportColumns' => $this->exportColumnOptions($this->recruitingExportColumns()),
            'sortableColumns' => $sortableColumns,
            'sort' => $sort,
            'density' => $this->resolveTableDensity($request, $resource),
            'densityCookieName' => $this->tableDensityCookieName($request, $resource),
            'savedViews' => $this->savedViewsFor($request, $resource),
            'currentView' => $currentView,
            'systemViews' => $this->recruitingSystemViews(),
            'selectedChurches' => $this->selectedFilterChurches($filters),
            'selectedRecruiters' => $this->selectedFilterRecruiters($filters),
            'unassignedRecruiterFilterValue' => self::UNASSIGNED_RECRUITER_FILTER,
            'missingStageFilterValue' => self::MISSING_STAGE_FILTER,
        ];
    }

    protected function resolveRecruitingColumns(Request $request, array $availableColumns, array $defaultColumns, mixed $view = null): array
    {
        $columns = collect($this->resolveColumns($request, $availableColumns + ['recruited_church' => 'Church'], $defaultColumns, $view))
            ->map(fn (string $column) => $column === 'recruited_church' ? 'home_church' : $column)
            ->unique()
            ->filter(fn (string $column) => array_key_exists($column, $availableColumns))
            ->values()
            ->all();

        return $columns === [] ? $defaultColumns : $columns;
    }

    protected function resolveRecruitingSort(Request $request, array $sortableColumns, mixed $view = null): array
    {
        $sort = $this->resolveSort($request, $sortableColumns + ['recruited_church' => $sortableColumns['home_church']], 'created_at', 'desc', $view);

        if ($sort['column'] === 'recruited_church') {
            $sort['column'] = 'home_church';
        }

        return $sort;
    }

    protected function resolveRecruitingFilters(Request $request, mixed $view = null): array
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults(), $view);
        $viewFilters = $view?->filters ?? [];
        $legacyChurchValues = collect([
            $request->has('recruited_church_id') ? $request->input('recruited_church_id') : ($viewFilters['recruited_church_id'] ?? ''),
            $request->has('recruited_church_ids') ? $request->input('recruited_church_ids') : ($viewFilters['recruited_church_ids'] ?? []),
        ])->flatten()->all();

        $rawInterestLevels = collect(array_merge($filters['interest_levels'], [$filters['interest_level']]));
        $includeMissingStage = $rawInterestLevels->contains(fn (mixed $level) => (string) $level === self::MISSING_STAGE_FILTER);

        $filters['interest_levels'] = $rawInterestLevels
            ->map(fn (mixed $level) => Person::normalizeInterestLevel((string) $level))
            ->filter()
            ->unique()
            ->values()
            ->all();
        if ($includeMissingStage) {
            $filters['interest_levels'][] = self::MISSING_STAGE_FILTER;
        }
        $filters['home_church_id'] = $this->positiveInteger($filters['home_church_id']) ?: '';
        $filters['home_church_ids'] = $this->normalizedIntegerSet(
            collect([$filters['home_church_ids'], $filters['home_church_id'], $legacyChurchValues])->flatten()->all()
        );
        $filters['church_status'] = in_array($filters['church_status'], ['has', 'none'], true) ? $filters['church_status'] : '';
        if ($filters['church_status'] === 'none') {
            $filters['home_church_ids'] = [];
        }
        $filters['recruiter_status'] = in_array($filters['recruiter_status'], ['assigned', 'unassigned'], true) ? $filters['recruiter_status'] : '';
        $rawRecruiterIds = collect([$filters['recruiter_ids'], $filters['recruiter_id']])->flatten();
        $filters['recruiter_id'] = $this->positiveInteger($filters['recruiter_id']) ?: '';

        if ($filters['recruiter_status'] === 'unassigned') {
            $filters['recruiter_status'] = '';
            $filters['recruiter_ids'] = [self::UNASSIGNED_RECRUITER_FILTER];
        } else {
            $includeUnassignedRecruiter = $filters['recruiter_status'] !== 'assigned'
                && $rawRecruiterIds->contains(fn (mixed $value) => (string) $value === self::UNASSIGNED_RECRUITER_FILTER);

            $filters['recruiter_ids'] = collect($this->normalizedIntegerSet($rawRecruiterIds->all()))
                ->when($includeUnassignedRecruiter, fn (Collection $ids) => $ids->prepend(self::UNASSIGNED_RECRUITER_FILTER))
                ->values()
                ->all();
        }

        $filters['hs_grad_years'] = $this->normalizedIntegerSet(
            array_merge($filters['hs_grad_years'], [$filters['hs_grad_year']])
        );
        $filters['hs_grad_year_groups'] = $this->normalizedStringSet($filters['hs_grad_year_groups'], [
            self::HS_GRAD_YEAR_GROUP_OLDER,
            self::HS_GRAD_YEAR_GROUP_MISSING,
        ]);
        $filters['origins'] = $this->normalizedStringSet(
            array_merge($filters['origins'], [$filters['origin']]),
            Person::ORIGINS
        );
        $filters['communication_status'] = in_array($filters['communication_status'], ['has', 'never', 'stale_14', 'stale_30'], true) ? $filters['communication_status'] : '';

        return $filters;
    }

    protected function filterOptions(): array
    {
        return [
            'hsGradYears' => Person::query()
                ->join('recruiting_profiles', 'recruiting_profiles.person_id', '=', 'people.id')
                ->whereNull('recruiting_profiles.inactive_at')
                ->whereNotNull('recruiting_profiles.hs_grad_year')
                ->where('recruiting_profiles.hs_grad_year', '>', self::OLDER_HS_GRAD_YEAR_CUTOFF)
                ->distinct()
                ->orderByDesc('recruiting_profiles.hs_grad_year')
                ->pluck('recruiting_profiles.hs_grad_year'),
            'hsGradYearGroupOptions' => [
                self::HS_GRAD_YEAR_GROUP_OLDER => self::OLDER_HS_GRAD_YEAR_CUTOFF.' & earlier',
                self::HS_GRAD_YEAR_GROUP_MISSING => 'No grad year',
            ],
            'gradYearGradeHints' => collect(range(7, 13))
                ->mapWithKeys(fn (int $grade) => [$this->gradYearForGrade($grade) => $this->gradeLabel($grade)])
                ->all(),
            'origins' => Person::ORIGINS,
            'majors' => Person::MAJORS_OF_INTEREST,
            'tagOptions' => Tag::query()
                ->active()
                ->forScope(Tag::SCOPE_RECRUITING)
                ->orderBy('name')
                ->get(['id', 'name']),
            'recruiterOptions' => $this->recruiterOptions(),
        ];
    }

    protected function filterDefaults(): array
    {
        return [
            'search' => '',
            'interest_level' => '',
            'interest_levels' => [],
            'home_church_id' => '',
            'home_church_ids' => [],
            'church_status' => '',
            'recruiter_id' => '',
            'recruiter_ids' => [],
            'recruiter_status' => '',
            'hs_grad_year' => '',
            'hs_grad_years' => [],
            'hs_grad_year_groups' => [],
            'age_min' => '',
            'age_max' => '',
            'gender' => '',
            'origin' => '',
            'origins' => [],
            'major' => '',
            'majors' => [],
            'tag_ids' => [],
            'has_email' => '',
            'has_phone' => '',
            'communication_status' => '',
        ];
    }

    protected function selectedIds(Request $request, string $key): Collection
    {
        return collect($request->input($key, []))
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
    }

    protected function selectedFilterChurches(array $filters)
    {
        $ids = collect($filters['home_church_ids'])
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return Church::query()
            ->whereKey($ids)
            ->get(['id', 'name', 'address_city', 'address_state'])
            ->keyBy('id');
    }

    protected function selectedFilterRecruiters(array $filters)
    {
        $ids = collect($filters['recruiter_ids'])
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return User::query()
            ->whereKey($ids)
            ->get(['id', 'name', 'email'])
            ->keyBy('id');
    }

    protected function activeRecruitingChurchOptions(): Collection
    {
        return Church::query()
            ->select(['churches.id', 'churches.name', 'churches.address_city', 'churches.address_state'])
            ->selectRaw('COUNT(people.id) as active_prospect_count')
            ->join('people', 'people.home_church_id', '=', 'churches.id')
            ->join('recruiting_profiles', function ($join) {
                $join->on('recruiting_profiles.person_id', '=', 'people.id')
                    ->whereNull('recruiting_profiles.inactive_at');
            })
            ->groupBy('churches.id', 'churches.name', 'churches.address_city', 'churches.address_state')
            ->orderBy('churches.name')
            ->get();
    }

    protected function recruitingColumns(): array
    {
        return [
            'name' => 'Name',
            'profiles' => 'Profiles',
            'stage' => 'Stage',
            'recruiter' => 'Recruiter',
            'home_church' => 'Church',
            'senior_pastor' => 'Pastor',
            'church_address' => 'Church Address',
            'personal_address' => 'Personal Address',
            'age' => 'Age',
            'hs_grad_year' => 'HS Grad',
            'grade' => 'Grade',
            'gender' => 'Gender',
            'origin' => 'Origin',
            'majors' => 'Majors',
            'tags' => 'Tags',
            'email' => 'Email',
            'phone' => 'Phone',
            'last_communication' => 'Last Comms',
            'last_engagement_at' => 'Last Engagement',
            'updated_at' => 'Updated',
        ];
    }

    protected function defaultRecruitingColumns(): array
    {
        return ['name', 'stage', 'recruiter', 'last_communication', 'age', 'hs_grad_year', 'home_church', 'origin', 'majors', 'phone', 'email'];
    }

    protected function recruitingExportColumns(): array
    {
        return [
            'Identity' => [
                'id' => ['label' => 'ID', 'value' => fn (Person $person) => $person->id],
                'name' => ['label' => 'Full Name', 'value' => fn (Person $person) => $person->full_name],
                'full_name_reversed' => ['label' => 'Full Name Reversed', 'value' => fn (Person $person) => collect([$person->last_name, $person->first_name])->filter()->join(', ')],
                'first_name' => ['label' => 'First Name', 'value' => fn (Person $person) => $person->first_name],
                'last_name' => ['label' => 'Last Name', 'value' => fn (Person $person) => $person->last_name],
                'gender' => ['label' => 'Gender', 'value' => fn (Person $person) => $this->csvTitle($person->gender)],
                'birthday' => ['label' => 'Birthday', 'value' => fn (Person $person) => $this->csvDate($person->birthday)],
                'age' => ['label' => 'Age', 'value' => fn (Person $person) => $person->age],
            ],
            'Recruiting' => [
                'stage' => ['label' => 'Stage', 'value' => fn (Person $person) => $person->recruitingStageLabel()],
                'engagement_stage' => ['label' => 'Engagement Stage Code', 'value' => fn (Person $person) => $person->recruitingProfile?->engagement_stage],
                'recruiter' => ['label' => 'Recruiter', 'value' => fn (Person $person) => $person->recruitingProfile?->recruiter?->name],
                'recruiter_id' => ['label' => 'Recruiter ID', 'value' => fn (Person $person) => $person->recruitingProfile?->recruiter_id],
                'hs_grad_year' => ['label' => 'HS Grad', 'value' => fn (Person $person) => $person->effectiveHsGradYear()],
                'grade' => ['label' => 'Grade', 'value' => fn (Person $person) => $person->recruitingProfile?->grade],
                'origin' => ['label' => 'Origin', 'value' => fn (Person $person) => $this->csvTitle($person->effectiveOrigin())],
                'majors' => ['label' => 'Majors', 'value' => fn (Person $person) => collect($person->effectiveMajorsOfInterest())->join(', ')],
                'recruited_church' => ['label' => 'Recruited Church', 'value' => fn (Person $person) => $person->recruitingProfile?->recruitedChurch?->display_name],
                'recruited_church_id' => ['label' => 'Recruited Church ID', 'value' => fn (Person $person) => $person->recruitingProfile?->recruited_church_id],
                'recruiting_tags' => ['label' => 'Recruiting Tags', 'value' => fn (Person $person) => $person->recruitingProfile?->tags?->pluck('name')->join(', ')],
                'person_tags' => ['label' => 'Person Tags', 'value' => fn (Person $person) => $person->tags->pluck('name')->join(', ')],
            ],
            'Contact' => [
                'email' => ['label' => 'Email', 'value' => fn (Person $person) => $person->email],
                'phone' => ['label' => 'Personal Phone', 'value' => fn (Person $person) => $person->formatted_phone],
                'mobile_phone' => ['label' => 'Mobile Phone', 'value' => fn (Person $person) => PersonPhone::format($person->getAttribute('mobile_phone'))],
                'home_phone' => ['label' => 'Home Phone', 'value' => fn (Person $person) => PersonPhone::format($person->getAttribute('home_phone'))],
                'mailing_list' => ['label' => 'Mailing List', 'value' => fn (Person $person) => $this->csvYesNo($person->mailing_list)],
            ],
            'Church' => [
                'home_church' => ['label' => 'Church (City, State)', 'value' => fn (Person $person) => $person->homeChurch?->display_name],
                'senior_pastor' => ['label' => 'Pastor', 'value' => fn (Person $person) => $person->homeChurch?->seniorPastor?->full_name],
                'church_name' => ['label' => 'Church Name', 'value' => fn (Person $person) => $person->homeChurch?->name],
                'church_phone' => ['label' => 'Church Phone', 'value' => fn (Person $person) => $person->homeChurch?->formatted_phone],
                'church_email' => ['label' => 'Church Email', 'value' => fn (Person $person) => $person->homeChurch?->email],
                'church_address' => ['label' => 'Church Address', 'value' => fn (Person $person) => $this->csvAddress($person->homeChurch?->address_street, $person->homeChurch?->address_city, $person->homeChurch?->address_state, $person->homeChurch?->address_zip)],
                'church_street' => ['label' => 'Church Street', 'value' => fn (Person $person) => $person->homeChurch?->address_street],
                'church_city' => ['label' => 'Church City', 'value' => fn (Person $person) => $person->homeChurch?->address_city],
                'church_state' => ['label' => 'Church State', 'value' => fn (Person $person) => $person->homeChurch?->address_state],
                'church_zip' => ['label' => 'Church Zip', 'value' => fn (Person $person) => $person->homeChurch?->address_zip],
            ],
            'Personal Address' => [
                'personal_address' => ['label' => 'Personal Address', 'value' => fn (Person $person) => $this->csvAddress($person->address_street, $person->address_city, $person->address_state, $person->address_zip)],
                'personal_street' => ['label' => 'Personal Street', 'value' => fn (Person $person) => $person->address_street],
                'personal_city' => ['label' => 'Personal City', 'value' => fn (Person $person) => $person->address_city],
                'personal_state' => ['label' => 'Personal State', 'value' => fn (Person $person) => $person->address_state],
                'personal_zip' => ['label' => 'Personal Zip', 'value' => fn (Person $person) => $person->address_zip],
            ],
            'Activity and Source' => [
                'last_communication' => ['label' => 'Last Comms', 'value' => fn (Person $person) => $this->lastCommunicationExportValue($person)],
                'last_contacted_at' => ['label' => 'Last Contacted', 'value' => fn (Person $person) => $this->csvDate($person->last_contacted_at)],
                'last_engagement_at' => ['label' => 'Last Engagement', 'value' => fn (Person $person) => $this->csvDate($person->last_engagement_at)],
                'pipedrive_id' => ['label' => 'Pipedrive ID', 'value' => fn (Person $person) => $this->externalSourceId($person, 'pipedrive')],
                'pipedrive_last_synced_at' => ['label' => 'Pipedrive Last Synced', 'value' => fn (Person $person) => $this->externalSourceLastSynced($person, 'pipedrive')],
                'created_at' => ['label' => 'Created', 'value' => fn (Person $person) => $this->csvDate($person->created_at)],
                'updated_at' => ['label' => 'Updated', 'value' => fn (Person $person) => $this->csvDate($person->updated_at)],
            ],
        ];
    }

    protected function recruitingSortableColumns(): array
    {
        return [
            'name' => fn (Builder $query, string $direction) => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction),
            'profiles' => fn (Builder $query, string $direction) => $query
                ->leftJoin('ministry_profiles as sort_ministry_profiles', 'sort_ministry_profiles.person_id', '=', 'people.id')
                ->leftJoin('academic_profiles as sort_academic_profiles', 'sort_academic_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderByRaw("case
                    when sort_ministry_profiles.id is null and sort_academic_profiles.id is null then 0
                    when sort_ministry_profiles.id is not null and sort_academic_profiles.id is null then 1
                    when sort_ministry_profiles.id is not null and sort_academic_profiles.id is not null then 2
                    when sort_ministry_profiles.id is null and sort_academic_profiles.id is not null then 3
                    else 4
                end {$direction}")
                ->orderBy('people.last_name')
                ->orderBy('people.first_name'),
            'stage' => fn (Builder $query, string $direction) => $query
                ->leftJoin('recruiting_profiles as sort_recruiting_profiles', 'sort_recruiting_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderByRaw($this->stageOrderCaseSql('sort_recruiting_profiles.engagement_stage').' '.$direction),
            'recruiter' => fn (Builder $query, string $direction) => $query
                ->leftJoin('recruiting_profiles as sort_recruiting_profiles', 'sort_recruiting_profiles.person_id', '=', 'people.id')
                ->leftJoin('users as sort_recruiters', 'sort_recruiters.id', '=', 'sort_recruiting_profiles.recruiter_id')
                ->select('people.*')
                ->orderBy('sort_recruiters.name', $direction),
            'home_church' => fn (Builder $query, string $direction) => $query
                ->leftJoin('churches as sort_home_churches', 'sort_home_churches.id', '=', 'people.home_church_id')
                ->select('people.*')
                ->orderBy('sort_home_churches.name', $direction),
            'senior_pastor' => fn (Builder $query, string $direction) => $query
                ->leftJoin('churches as sort_senior_pastor_churches', 'sort_senior_pastor_churches.id', '=', 'people.home_church_id')
                ->leftJoin('people as sort_senior_pastors', 'sort_senior_pastors.id', '=', 'sort_senior_pastor_churches.senior_pastor_id')
                ->select('people.*')
                ->orderBy('sort_senior_pastors.last_name', $direction)
                ->orderBy('sort_senior_pastors.first_name', $direction),
            'age' => fn (Builder $query, string $direction) => $query
                ->orderByRaw('case when birthday is null then 1 else 0 end')
                ->orderBy('birthday', $direction === 'asc' ? 'desc' : 'asc'),
            'hs_grad_year' => fn (Builder $query, string $direction) => $query
                ->leftJoin('recruiting_profiles as sort_recruiting_profiles', 'sort_recruiting_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_recruiting_profiles.hs_grad_year', $direction),
            'origin' => fn (Builder $query, string $direction) => $query
                ->leftJoin('recruiting_profiles as sort_recruiting_profiles', 'sort_recruiting_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_recruiting_profiles.origin', $direction),
            'email' => 'email',
            'phone' => 'phone',
            'last_communication' => fn (Builder $query, string $direction) => $query
                ->leftJoinSub($this->lastCommunicationSortQuery(), 'sort_last_communications', fn ($join) => $join->on('sort_last_communications.person_id', '=', 'people.id'))
                ->orderByRaw('CASE WHEN sort_last_communications.last_communication_at IS NULL THEN '.($direction === 'asc' ? '0' : '1').' ELSE '.($direction === 'asc' ? '1' : '0').' END')
                ->orderBy('sort_last_communications.last_communication_at', $direction)
                ->orderBy('people.last_name')
                ->orderBy('people.first_name'),
            'last_engagement_at' => fn (Builder $query, string $direction) => $query
                ->orderByRaw('CASE WHEN people.last_engagement_at IS NULL THEN '.($direction === 'asc' ? '0' : '1').' ELSE '.($direction === 'asc' ? '1' : '0').' END')
                ->orderBy('people.last_engagement_at', $direction)
                ->orderBy('people.last_name')
                ->orderBy('people.first_name'),
            'updated_at' => 'updated_at',
            'created_at' => 'created_at',
        ];
    }

    protected function recruitingSystemViews(): array
    {
        return [
            ['name' => 'All Prospects', 'url' => route('recruiting.index')],
            [
                'name' => 'My Prospects',
                'url' => route('recruiting.index', [
                    'recruiter_ids' => [request()->user()->id],
                    'interest_levels' => collect(Person::INTEREST_LEVELS)
                        ->reject(fn (string $level) => $level === 'Not Interested')
                        ->values()
                        ->all(),
                    'columns' => $this->defaultRecruitingColumns(),
                    'sort' => 'last_communication',
                    'direction' => 'asc',
                ]),
            ],
        ];
    }

    protected function stageOrderCaseSql(string $column): string
    {
        $cases = collect(Person::INTEREST_LEVELS)
            ->map(fn (string $level, int $index) => "when '{$this->stageSqlValue($level)}' then ".($index + 1))
            ->join(' ');

        return "case {$column} {$cases} else 999 end";
    }

    protected function stageSqlValue(string $level): string
    {
        return str_replace("'", "''", Person::stageFromInterestLevel($level) ?? '');
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $query->searchNameContact($filters['search']);
            })
            ->when($filters['interest_levels'] !== [], fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $this->applyInterestLevelFilter($profileQuery, $filters['interest_levels'])))
            ->when($filters['home_church_ids'] !== [], fn (Builder $query) => $query->whereIn('home_church_id', $filters['home_church_ids']))
            ->when($filters['church_status'] === 'has', fn (Builder $query) => $query->whereNotNull('home_church_id'))
            ->when($filters['church_status'] === 'none', fn (Builder $query) => $query->whereNull('home_church_id'))
            ->when($filters['recruiter_status'] === 'assigned', fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->whereNotNull('recruiter_id')))
            ->when($this->hasRecruiterFilter($filters), fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $this->applyRecruiterFilter($profileQuery, $filters)))
            ->when($this->hasSchoolYearFilter($filters), fn (Builder $query) => $this->applySchoolYearFilter($query, $filters))
            ->when($this->hasAgeRange($filters), fn (Builder $query) => $this->applyAgeRangeFilter($query, $filters))
            ->when($filters['gender'] !== '', fn (Builder $query) => $query->where('gender', $filters['gender']))
            ->when($filters['tag_ids'] !== [], fn (Builder $query) => $query->whereHas('recruitingProfile.tags', fn (Builder $tagQuery) => $tagQuery->active()->forScope(Tag::SCOPE_RECRUITING)->whereIn('tags.id', collect($filters['tag_ids'])->map(fn (mixed $id) => (int) $id)->filter()->all())))
            ->when($filters['origins'] !== [], fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->whereIn('origin', $filters['origins'])))
            ->when($this->selectedMajorFilters($filters)->isNotEmpty(), fn (Builder $query) => $query->whereHas('recruitingProfile', function (Builder $profileQuery) use ($filters) {
                $profileQuery->where(function (Builder $majorQuery) use ($filters) {
                    $this->selectedMajorFilters($filters)->each(fn (string $major) => $majorQuery->orWhereJsonContains('majors_of_interest', $major));
                });
            }))
            ->when($filters['has_email'] !== '', function (Builder $query) use ($filters) {
                $filters['has_email'] === 'yes'
                    ? $query->whereNotNull('email')->where('email', '!=', '')
                    : $query->where(function (Builder $emailQuery) {
                        $emailQuery->whereNull('email')->orWhere('email', '');
                    });
            })
            ->when($filters['has_phone'] !== '', function (Builder $query) use ($filters) {
                $filters['has_phone'] === 'yes'
                    ? $query->whereNotNull('phone')->where('phone', '!=', '')
                    : $query->where(function (Builder $phoneQuery) {
                        $phoneQuery->whereNull('phone')->orWhere('phone', '');
                    });
            })
            ->when($filters['communication_status'] !== '', function (Builder $query) use ($filters) {
                $this->applyCommunicationStatusFilter($query, $filters['communication_status']);
            });
    }

    protected function recruitingOverview(int $currentUserId): array
    {
        $query = DB::table('recruiting_profiles')
            ->join('people', 'people.id', '=', 'recruiting_profiles.person_id')
            ->whereNull('recruiting_profiles.inactive_at')
            ->selectRaw('COUNT(*) as recruiting_people')
            ->selectRaw('SUM(CASE WHEN recruiting_profiles.recruiter_id = ? THEN 1 ELSE 0 END) as assigned_to_me', [$currentUserId])
            ->selectRaw('SUM(CASE WHEN recruiting_profiles.recruiter_id IS NULL THEN 1 ELSE 0 END) as unassigned_recruiter')
            ->selectRaw("SUM(CASE WHEN (people.email IS NULL OR people.email = '') AND (people.phone IS NULL OR people.phone = '') THEN 1 ELSE 0 END) as missing_contact")
            ->selectRaw('SUM(CASE WHEN recruiting_profiles.engagement_stage IS NULL THEN 1 ELSE 0 END) as missing_stage');

        foreach (Person::INTEREST_LEVELS as $level) {
            $stage = Person::stageFromInterestLevel($level);
            $query->selectRaw('SUM(CASE WHEN recruiting_profiles.engagement_stage = ? THEN 1 ELSE 0 END) as stage_'.$stage, [$stage]);
        }

        $overview = $query->first();

        return [
            'stats' => [
                'recruiting_people' => (int) ($overview->recruiting_people ?? 0),
                'assigned_to_me' => (int) ($overview->assigned_to_me ?? 0),
                'unassigned_recruiter' => (int) ($overview->unassigned_recruiter ?? 0),
                'missing_contact' => (int) ($overview->missing_contact ?? 0),
                'missing_stage' => (int) ($overview->missing_stage ?? 0),
            ],
            'pipeline' => collect(Person::INTEREST_LEVELS)
                ->map(function (string $level) use ($overview) {
                    $stage = Person::stageFromInterestLevel($level);

                    return [
                        'level' => $level,
                        'count' => (int) ($overview->{'stage_'.$stage} ?? 0),
                    ];
                }),
        ];
    }

    protected function loadActivitySummaryData(Collection $people): void
    {
        if ($people->isEmpty()) {
            return;
        }

        $personIds = $people->pluck('id')->map(fn (mixed $id) => (int) $id)->all();
        $communications = $this->latestActivitySummaryRows($personIds, 'communication', true)->keyBy('person_id');
        $people->each(function (Person $person) use ($communications): void {
            $communication = $communications->get($person->id);

            $person->setAttribute('last_communication_at', $communication?->occurred_at);
            $person->setAttribute('last_communication_type', $communication?->type);
            $person->setAttribute('last_communication_title', $communication?->title);
            $person->setAttribute('last_communication_excerpt', $communication?->body !== null ? substr((string) $communication->body, 0, 180) : null);
        });
    }

    // Keep activity summaries out of the paginated index query: joining these derived tables before paginate()
    // makes the paginator count materialize them too. The index loads only the current page; exports use joins.
    protected function withActivitySummaryData(Builder $query): Builder
    {
        return $query
            ->select('people.*')
            ->leftJoinSub($this->latestActivitySummaryQuery('communication', true), 'last_communications', fn ($join) => $join->on('last_communications.person_id', '=', 'people.id'))
            ->addSelect([
                'last_communications.occurred_at as last_communication_at',
                'last_communications.type as last_communication_type',
                'last_communications.title as last_communication_title',
            ])
            ->selectRaw('substr(last_communications.body, 1, 180) as last_communication_excerpt');
    }

    protected function latestActivitySummaryRows(array $personIds, ?string $category = null, bool $includeBody = false): Collection
    {
        $rankedActivities = DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->whereIn('activity_targets.target_id', $personIds)
            ->when($category !== null, fn ($query) => $query->where('activities.category', $category))
            ->select([
                'activity_targets.target_id as person_id',
                'activities.occurred_at',
                'activities.type',
                'activities.title',
            ])
            ->when($includeBody, fn ($query) => $query->addSelect('activities.body'))
            // Window once over the current page instead of running seven correlated subqueries per visible row.
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY activity_targets.target_id ORDER BY activities.occurred_at DESC, activities.id DESC) as activity_rank');

        return DB::query()
            ->fromSub($rankedActivities, 'ranked_activities')
            ->where('activity_rank', 1)
            ->get();
    }

    protected function latestActivitySummaryQuery(?string $category = null, bool $includeBody = false)
    {
        $rankedActivities = DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->when($category !== null, fn ($query) => $query->where('activities.category', $category))
            ->select([
                'activity_targets.target_id as person_id',
                'activities.occurred_at',
                'activities.type',
                'activities.title',
            ])
            ->when($includeBody, fn ($query) => $query->addSelect('activities.body'))
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY activity_targets.target_id ORDER BY activities.occurred_at DESC, activities.id DESC) as activity_rank');

        return DB::query()
            ->fromSub($rankedActivities, 'ranked_activities')
            ->where('activity_rank', 1);
    }

    protected function applyInterestLevelFilter(Builder $query, array $interestLevels): Builder
    {
        $levels = collect($interestLevels);
        $stages = $levels
            ->reject(fn (string $level) => $level === self::MISSING_STAGE_FILTER)
            ->map(fn (string $level) => Person::stageFromInterestLevel($level))
            ->filter()
            ->values()
            ->all();
        $includeMissingStage = $levels->contains(fn (string $level) => $level === self::MISSING_STAGE_FILTER);

        return $query->where(function (Builder $stageQuery) use ($stages, $includeMissingStage) {
            if ($stages !== []) {
                $stageQuery->whereIn('engagement_stage', $stages);
            }

            if ($includeMissingStage) {
                $stages === []
                    ? $stageQuery->whereNull('engagement_stage')
                    : $stageQuery->orWhereNull('engagement_stage');
            }
        });
    }

    protected function applyCommunicationStatusFilter(Builder $query, string $status): Builder
    {
        return match ($status) {
            'has' => $query->whereExists($this->communicationExistsQuery()),
            'never' => $query->whereNotExists($this->communicationExistsQuery()),
            'stale_14' => $query->where(function (Builder $staleQuery) {
                $staleQuery->whereNotExists($this->communicationExistsQuery())
                    ->orWhereExists($this->communicationBeforeQuery(now()->subDays(14)));
            }),
            'stale_30' => $query->where(function (Builder $staleQuery) {
                $staleQuery->whereNotExists($this->communicationExistsQuery())
                    ->orWhereExists($this->communicationBeforeQuery(now()->subDays(30)));
            }),
            default => $query,
        };
    }

    protected function communicationExistsQuery()
    {
        return DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->where('activities.category', 'communication')
            ->whereColumn('activity_targets.target_id', 'people.id');
    }

    protected function communicationBeforeQuery(Carbon $cutoff)
    {
        return DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->where('activities.category', 'communication')
            ->whereColumn('activity_targets.target_id', 'people.id')
            ->groupBy('activity_targets.target_id')
            ->havingRaw('MAX(activities.occurred_at) <= ?', [$cutoff]);
    }

    protected function lastCommunicationSortQuery()
    {
        return DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->where('activities.category', 'communication')
            ->groupBy('activity_targets.target_id')
            ->selectRaw('activity_targets.target_id as person_id, MAX(activities.occurred_at) as last_communication_at');
    }

    protected function lastCommunicationExportValue(Person $person): string
    {
        if (! $person->last_communication_at) {
            return '';
        }

        return collect([
            $person->last_communication_type ? str($person->last_communication_type)->replace('_', ' ')->title()->toString() : null,
            $this->csvDate($person->last_communication_at),
        ])->filter()->join(' - ');
    }

    protected function selectedMajorFilters(array $filters): Collection
    {
        return collect($filters['majors'])
            ->push($filters['major'])
            ->filter()
            ->unique()
            ->values();
    }

    protected function hasRecruiterFilter(array $filters): bool
    {
        return $this->selectedRecruiterFilterIds($filters) !== [] || $this->includesUnassignedRecruiterFilter($filters);
    }

    protected function applyRecruiterFilter(Builder $query, array $filters): Builder
    {
        $recruiterIds = $this->selectedRecruiterFilterIds($filters);
        $includeUnassigned = $this->includesUnassignedRecruiterFilter($filters);

        return $query->where(function (Builder $recruiterQuery) use ($recruiterIds, $includeUnassigned) {
            if ($recruiterIds !== []) {
                $recruiterQuery->whereIn('recruiter_id', $recruiterIds);
            }

            if ($includeUnassigned) {
                $recruiterIds === []
                    ? $recruiterQuery->whereNull('recruiter_id')
                    : $recruiterQuery->orWhereNull('recruiter_id');
            }
        });
    }

    protected function selectedRecruiterFilterIds(array $filters): array
    {
        return $this->normalizedIntegerSet($filters['recruiter_ids']);
    }

    protected function includesUnassignedRecruiterFilter(array $filters): bool
    {
        return collect($filters['recruiter_ids'])
            ->contains(fn (mixed $value) => (string) $value === self::UNASSIGNED_RECRUITER_FILTER);
    }

    protected function hasSchoolYearFilter(array $filters): bool
    {
        return $filters['hs_grad_years'] !== [] || $filters['hs_grad_year_groups'] !== [];
    }

    protected function applySchoolYearFilter(Builder $query, array $filters): Builder
    {
        $exactYears = $this->normalizedIntegerSet($filters['hs_grad_years']);
        $groups = $filters['hs_grad_year_groups'];

        return $query->whereHas('recruitingProfile', function (Builder $profileQuery) use ($exactYears, $groups) {
            $profileQuery->where(function (Builder $yearQuery) use ($exactYears, $groups) {
                $hasCondition = false;

                if ($exactYears !== []) {
                    $yearQuery->whereIn('hs_grad_year', $exactYears);
                    $hasCondition = true;
                }

                if (in_array(self::HS_GRAD_YEAR_GROUP_OLDER, $groups, true)) {
                    $hasCondition
                        ? $yearQuery->orWhere('hs_grad_year', '<=', self::OLDER_HS_GRAD_YEAR_CUTOFF)
                        : $yearQuery->where('hs_grad_year', '<=', self::OLDER_HS_GRAD_YEAR_CUTOFF);
                    $hasCondition = true;
                }

                if (in_array(self::HS_GRAD_YEAR_GROUP_MISSING, $groups, true)) {
                    $hasCondition
                        ? $yearQuery->orWhereNull('hs_grad_year')
                        : $yearQuery->whereNull('hs_grad_year');
                }
            });
        });
    }

    protected function gradYearForGrade(int $grade): int
    {
        return $this->schoolYearEnd() + 12 - $grade;
    }

    protected function gradeLabel(int $grade): string
    {
        $suffix = match ($grade) {
            11, 12, 13 => 'th',
            default => match ($grade % 10) {
                1 => 'st',
                2 => 'nd',
                3 => 'rd',
                default => 'th',
            },
        };

        return $grade.$suffix.' grade';
    }

    protected function hasAgeRange(array $filters): bool
    {
        return $this->positiveInteger($filters['age_min']) !== null || $this->positiveInteger($filters['age_max']) !== null;
    }

    protected function applyAgeRangeFilter(Builder $query, array $filters): Builder
    {
        $min = $this->positiveInteger($filters['age_min']);
        $max = $this->positiveInteger($filters['age_max']);

        return $query
            ->whereNotNull('birthday')
            ->when($min !== null, fn (Builder $query) => $query->whereDate('birthday', '<=', now()->subYears($min)->toDateString()))
            ->when($max !== null, fn (Builder $query) => $query->whereDate('birthday', '>=', now()->subYears($max + 1)->addDay()->toDateString()));
    }

    protected function positiveInteger(mixed $value): ?int
    {
        if ($value === '' || $value === null || ! ctype_digit((string) $value)) {
            return null;
        }

        return (int) $value;
    }

    protected function normalizedStringSet(array $values, array $allowed): array
    {
        return collect($values)
            ->map(fn (mixed $value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '' && in_array($value, $allowed, true))
            ->unique()
            ->values()
            ->all();
    }

    protected function normalizedIntegerSet(array $values, ?array $allowed = null): array
    {
        return collect($values)
            ->map(fn (mixed $value) => $this->positiveInteger($value))
            ->filter(fn (?int $value) => $value !== null && ($allowed === null || in_array($value, $allowed, true)))
            ->unique()
            ->values()
            ->all();
    }

    protected function recruiterOptions(): Collection
    {
        return User::query()
            ->assignableRecruiters()
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    protected function activeRecruiterExists(mixed $id): bool
    {
        return User::query()
            ->assignableRecruiters()
            ->whereKey($id)
            ->exists();
    }

    protected function schoolYearEnd(): int
    {
        [$startMonth, $startDay] = array_map('intval', explode('-', AppSetting::schoolYearStartsOn()));
        $today = now();

        return $today->copy()->month($startMonth)->day($startDay)->startOfDay()->lte($today)
            ? $today->year + 1
            : $today->year;
    }
}
