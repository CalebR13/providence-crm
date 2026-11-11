<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\EmailBroadcast;
use App\Models\MinistryProfile;
use App\Models\Person;
use App\Models\Tag;
use App\Services\CampaignEnrollmentService;
use App\Support\PersonPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class MinistryController extends Controller
{
    public function index(Request $request): View
    {
        $data = $this->tableState($request);

        $baseQuery = Person::query()->whereHas('ministryProfile');

        $people = $this->applySort($this->applyFilters((clone $baseQuery), $data['filters']), $data['sort'], $data['sortableColumns'])
            ->with([
                'homeChurch:id,name,senior_pastor_id,address_street,address_city,address_state,address_zip',
                'homeChurch.seniorPastor:id,first_name,last_name',
                'ministryProfile:id,person_id,primary_role',
                'ministryProfile.tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status'),
                'churchAffiliations:id,person_id,church_id,role,is_current,is_primary',
                'tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status'),
            ])
            ->paginate($data['perPage'])
            ->withQueryString();

        $roleCounts = collect(Person::MINISTRY_ROLE_OPTIONS)
            ->except('member')
            ->map(fn (string $label, string $role) => [
                'role' => $role,
                'label' => $label,
                'count' => (clone $baseQuery)->whereHas('ministryProfile', fn (Builder $query) => $query->where('primary_role', $role))->count(),
                'href' => route('segments.ministry.index', array_filter(array_merge($request->except('page'), ['ministry_role' => $role]))),
            ])
            ->filter(fn (array $role) => $role['count'] > 0)
            ->sortByDesc('count')
            ->take(4)
            ->values();

        return view('segments.ministry.index', array_merge($data, $this->campaignEnrollmentOptions($request), [
            'people' => $people,
            'roleCounts' => $roleCounts,
            'stats' => [
                'ministry_people' => (clone $baseQuery)->count(),
                'missing_home_church' => (clone $baseQuery)->whereNull('home_church_id')->count(),
                'missing_contact' => (clone $baseQuery)
                    ->where(function (Builder $query) {
                        $query->whereNull('email')->orWhere('email', '');
                    })
                    ->where(function (Builder $query) {
                        $query->whereNull('phone')->orWhere('phone', '');
                    })
                    ->count(),
            ],
        ]));
    }

    public function filters(Request $request): View
    {
        return view('segments.ministry._filters-drawer', array_merge($this->tableState($request), [
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
        ]));
    }

    public function churchOptions(Request $request): View
    {
        $filters = $this->resolveMinistryFilters($request);
        $query = trim((string) $request->query('q', ''));

        return view('segments._church-filter-options', [
            'churches' => $this->activeMinistryChurchOptions($query, collect($filters['home_church_ids'])),
            'selectedChurchIds' => collect($filters['home_church_ids'])->map(fn (mixed $id) => (string) $id),
            'churchStatus' => $filters['church_status'],
            'query' => $query,
            'searchUrl' => route('segments.ministry.church-options'),
            'fieldIdPrefix' => 'ministry_church_filter',
            'clearEvent' => 'clear-ministry-churches',
            'countAttribute' => 'active_ministry_person_count',
            'countLabel' => 'ministry person',
            'emptyMessage' => mb_strlen($query) < 2 ? 'Type at least 2 letters to search churches.' : 'No churches match this search.',
        ]);
    }

    public function bulkEmails(Request $request): JsonResponse
    {
        $filters = $this->resolveMinistryFilters($request);
        $excludedIds = $this->selectedIds($request, 'exclude_ids');

        $emails = $this->applyFilters(Person::query()->whereHas('ministryProfile'), $filters)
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
        $filters = $this->resolveMinistryFilters($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $exportColumns = $this->resolveExportColumns($request, $this->ministryExportColumns(), ['name', 'home_church', 'ministry_role', 'tags', 'phone', 'email']);
        $query = Person::query()
            ->whereHas('ministryProfile')
            ->with(['homeChurch', 'ministryProfile.tags' => fn ($query) => $query->active(), 'churchAffiliations', 'externalReferences', 'tags' => fn ($query) => $query->active()]);

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            $query->whereKey($ids->all());
        }

        return $this->streamCsvExport(
            $query,
            $exportColumns,
            'ministry-export-'.now()->format('Y-m-d-His').'.csv',
            fn (Builder $query) => $query->orderBy('last_name')->orderBy('first_name')
        );
    }

    public function bulkBroadcast(Request $request): RedirectResponse
    {
        $filters = $this->resolveMinistryFilters($request);
        $query = $this->bulkSelectionQuery(
            $request,
            Person::query()->whereHas('ministryProfile'),
            fn (Builder $query) => $this->applyFilters($query, $filters),
        );

        return $this->startBroadcast($request, EmailBroadcast::SOURCE_MINISTRY, $this->bulkBroadcastSummary($request), $query);
    }

    public function bulkApplyTag(Request $request): RedirectResponse
    {
        $filters = $this->resolveMinistryFilters($request);
        $validated = $this->validateBulkApplyTagRequest($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->whereHas('ministryProfile');

        if ($validated['selection_mode'] === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            if ($ids->isEmpty()) {
                return back()->withErrors(['selection' => 'Select at least one ministry person.']);
            }

            $query->whereKey($ids->all());
        }

        $tag = Tag::query()->active()->forScope(Tag::SCOPE_MINISTRY)->findOrFail((int) $validated['bulk_tag_id']);
        $updated = $this->applyBulkTagToProfiles($query, $tag, MinistryProfile::class, $request->user());

        return back()->with('status', $this->bulkApplyTagStatus($tag, $updated));
    }

    public function bulkCampaign(Request $request, CampaignEnrollmentService $service): RedirectResponse
    {
        $filters = $this->resolveMinistryFilters($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->whereHas('ministryProfile');

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            abort_if($ids->isEmpty(), 422, 'Select at least one ministry person.');
            $query->whereKey($ids->all());
        }

        return $this->enrollPeopleInCampaign($request, $query, $service);
    }

    protected function tableState(Request $request): array
    {
        $resource = 'ministry';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->ministryColumns();
        $defaultColumns = ['name', 'home_church', 'ministry_role', 'tags', 'phone', 'email'];
        $sortableColumns = $this->ministrySortableColumns();
        $filters = $this->resolveMinistryFilters($request, $currentView);
        $selectedColumns = $this->resolveColumns($request, $availableColumns, $defaultColumns, $currentView);

        return [
            'filters' => $filters,
            'perPage' => $perPage,
            'perPageOptions' => [50, 100, 200],
            'perPageCookieName' => $this->tablePerPageCookieName($request),
            'preferenceCookieScope' => $this->tablePreferenceCookieScope($request),
            'resource' => $resource,
            'availableColumns' => $availableColumns,
            'selectedColumns' => $selectedColumns,
            'exportColumns' => $this->exportColumnOptions($this->ministryExportColumns()),
            'sortableColumns' => $sortableColumns,
            'sort' => $this->resolveSort($request, $sortableColumns, 'name', 'asc', $currentView),
            'density' => $this->resolveTableDensity($request, $resource),
            'densityCookieName' => $this->tableDensityCookieName($request, $resource),
            'savedViews' => $this->savedViewsFor($request, $resource),
            'currentView' => $currentView,
            'systemViews' => $this->ministrySystemViews(),
            'selectedChurches' => $this->selectedFilterChurches($filters),
            'states' => Church::query()
                ->whereHas('homePeople.ministryProfile')
                ->whereNotNull('address_state')
                ->where('address_state', '!=', '')
                ->distinct()
                ->orderBy('address_state')
                ->pluck('address_state'),
            'tagOptions' => Tag::query()
                ->active()
                ->forScope(Tag::SCOPE_MINISTRY)
                ->orderBy('name')
                ->get(['id', 'name']),
        ];
    }

    protected function filterDefaults(): array
    {
        return [
            'search' => '',
            'ministry_role' => '',
            'home_church_id' => '',
            'home_church_ids' => [],
            'church_status' => '',
            'states' => [],
            'missing_home_church' => '',
            'missing_contact' => '',
            'tag_ids' => [],
        ];
    }

    protected function resolveMinistryFilters(Request $request, mixed $view = null): array
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults(), $view);

        $filters['home_church_id'] = $this->positiveInteger($filters['home_church_id']) ?: '';
        $filters['home_church_ids'] = $this->normalizedIntegerSet(
            collect([$filters['home_church_ids'], $filters['home_church_id']])->flatten()->all()
        );
        $filters['church_status'] = in_array($filters['church_status'], ['has', 'none'], true) ? $filters['church_status'] : '';
        $filters['states'] = collect($filters['states'])->map(fn (mixed $state) => trim((string) $state))->filter()->unique()->values()->all();

        if ($filters['missing_home_church'] === 'yes') {
            $filters['church_status'] = 'none';
        }

        if ($filters['church_status'] === 'none') {
            $filters['home_church_ids'] = [];
        }

        return $filters;
    }

    protected function ministryColumns(): array
    {
        return [
            'name' => 'Name',
            'home_church' => 'Church',
            'church_address' => 'Church Address',
            'personal_address' => 'Personal Address',
            'ministry_role' => 'Ministry Role',
            'tags' => 'Tags',
            'phone' => 'Phone',
            'email' => 'Email',
            'updated_at' => 'Updated',
        ];
    }

    protected function ministryExportColumns(): array
    {
        return [
            'Identity' => [
                'id' => ['label' => 'ID', 'value' => fn (Person $person) => $person->id],
                'name' => ['label' => 'Full Name', 'value' => fn (Person $person) => $person->full_name],
                'full_name_reversed' => ['label' => 'Full Name Reversed', 'value' => fn (Person $person) => collect([$person->last_name, $person->first_name])->filter()->join(', ')],
                'first_name' => ['label' => 'First Name', 'value' => fn (Person $person) => $person->first_name],
                'last_name' => ['label' => 'Last Name', 'value' => fn (Person $person) => $person->last_name],
                'gender' => ['label' => 'Gender', 'value' => fn (Person $person) => $this->csvTitle($person->gender)],
            ],
            'Ministry' => [
                'ministry_role' => ['label' => 'Ministry Role', 'value' => fn (Person $person) => $person->ministry_role_label],
                'tags' => ['label' => 'Tags', 'value' => fn (Person $person) => $person->ministryProfile?->tags?->pluck('name')->join(', ')],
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
                'last_contacted_at' => ['label' => 'Last Contacted', 'value' => fn (Person $person) => $this->csvDate($person->last_contacted_at)],
                'last_engagement_at' => ['label' => 'Last Engagement', 'value' => fn (Person $person) => $this->csvDate($person->last_engagement_at)],
                'pipedrive_id' => ['label' => 'Pipedrive ID', 'value' => fn (Person $person) => $this->externalSourceId($person, 'pipedrive')],
                'pipedrive_last_synced_at' => ['label' => 'Pipedrive Last Synced', 'value' => fn (Person $person) => $this->externalSourceLastSynced($person, 'pipedrive')],
                'created_at' => ['label' => 'Created', 'value' => fn (Person $person) => $this->csvDate($person->created_at)],
                'updated_at' => ['label' => 'Updated', 'value' => fn (Person $person) => $this->csvDate($person->updated_at)],
            ],
        ];
    }

    protected function ministrySortableColumns(): array
    {
        return [
            'name' => fn (Builder $query, string $direction) => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction),
            'home_church' => fn (Builder $query, string $direction) => $query
                ->leftJoin('churches as sort_home_churches', 'sort_home_churches.id', '=', 'people.home_church_id')
                ->select('people.*')
                ->orderBy('sort_home_churches.name', $direction),
            'ministry_role' => fn (Builder $query, string $direction) => $query
                ->leftJoin('ministry_profiles as sort_ministry_profiles', 'sort_ministry_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_ministry_profiles.primary_role', $direction),
            'email' => 'email',
            'phone' => 'phone',
            'updated_at' => 'updated_at',
        ];
    }

    protected function ministrySystemViews(): array
    {
        return [
            ['name' => 'All ministry people', 'url' => route('segments.ministry.index')],
            ['name' => 'Missing church', 'url' => route('segments.ministry.index', ['missing_home_church' => 'yes'])],
            ['name' => 'Missing contact', 'url' => route('segments.ministry.index', ['missing_contact' => 'yes'])],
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

    protected function activeMinistryChurchOptions(string $search = '', ?Collection $selectedIds = null): Collection
    {
        $selectedIds = ($selectedIds ?? collect())
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
        $tokens = $this->searchTokens($search);

        if ($tokens === [] && $selectedIds->isEmpty()) {
            return collect();
        }

        return Church::query()
            ->select(['churches.id', 'churches.name', 'churches.address_city', 'churches.address_state'])
            ->selectRaw('COUNT(people.id) as active_ministry_person_count')
            ->join('people', 'people.home_church_id', '=', 'churches.id')
            ->join('ministry_profiles', 'ministry_profiles.person_id', '=', 'people.id')
            ->when($tokens !== [], function (Builder $query) use ($tokens, $selectedIds): void {
                $query->where(function (Builder $query) use ($tokens, $selectedIds): void {
                    $query->where(function (Builder $query) use ($tokens): void {
                        foreach ($tokens as $token) {
                            $like = '%'.$token.'%';

                            $query->where(function (Builder $term) use ($like): void {
                                $term
                                    ->where('churches.name', 'like', $like)
                                    ->orWhere('churches.address_city', 'like', $like)
                                    ->orWhere('churches.address_state', 'like', $like);
                            });
                        }
                    });

                    if ($selectedIds->isNotEmpty()) {
                        $query->orWhereIn('churches.id', $selectedIds->all());
                    }
                });
            })
            ->when($tokens === [] && $selectedIds->isNotEmpty(), fn (Builder $query) => $query->whereIn('churches.id', $selectedIds->all()))
            ->groupBy('churches.id', 'churches.name', 'churches.address_city', 'churches.address_state')
            ->when($selectedIds->isNotEmpty(), fn (Builder $query) => $query->orderByRaw('CASE WHEN churches.id IN ('.$selectedIds->join(',').') THEN 0 ELSE 1 END'))
            ->orderBy('churches.name')
            ->limit(25 + $selectedIds->count())
            ->get();
    }

    private function searchTokens(string $query): array
    {
        if (mb_strlen($query) < 2) {
            return [];
        }

        return collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($query)) ?: [])
            ->map(fn (string $token) => trim($token))
            ->filter(fn (string $token) => mb_strlen($token) >= 2)
            ->values()
            ->all();
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $query->searchNameContact($filters['search']);
            })
            ->when($filters['ministry_role'] !== '', fn (Builder $query) => $query->whereHas('ministryProfile', fn (Builder $profileQuery) => $profileQuery->where('primary_role', $filters['ministry_role'])))
            ->when($filters['home_church_ids'] !== [], fn (Builder $query) => $query->whereIn('home_church_id', $filters['home_church_ids']))
            ->when($filters['church_status'] === 'has', fn (Builder $query) => $query->whereNotNull('home_church_id'))
            ->when($filters['church_status'] === 'none', fn (Builder $query) => $query->whereNull('home_church_id'))
            ->when($filters['states'] !== [], fn (Builder $query) => $query->whereHas('homeChurch', fn (Builder $churchQuery) => $churchQuery->whereIn('address_state', $filters['states'])))
            ->when($filters['tag_ids'] !== [], fn (Builder $query) => $query->whereHas('ministryProfile.tags', fn (Builder $tagQuery) => $tagQuery->active()->forScope(Tag::SCOPE_MINISTRY)->whereIn('tags.id', collect($filters['tag_ids'])->map(fn (mixed $id) => (int) $id)->filter()->all())))
            ->when($filters['missing_contact'] === 'yes', function (Builder $query) {
                $query
                    ->where(function (Builder $query) {
                        $query->whereNull('email')->orWhere('email', '');
                    })
                    ->where(function (Builder $query) {
                        $query->whereNull('phone')->orWhere('phone', '');
                    });
            });
    }

    protected function positiveInteger(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $value = (int) $value;

        if ($value <= 0) {
            return null;
        }

        return $value;
    }

    protected function normalizedIntegerSet(array $values): array
    {
        return collect($values)
            ->map(fn (mixed $value) => $this->positiveInteger($value))
            ->filter(fn (?int $value) => $value !== null)
            ->unique()
            ->values()
            ->all();
    }
}
