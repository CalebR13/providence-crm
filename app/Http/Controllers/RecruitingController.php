<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class RecruitingController extends Controller
{
    public function index(Request $request): View
    {
        $data = $this->tableState($request);

        $baseQuery = Person::query()
            ->whereHas('recruitingProfile');

        $pipeline = collect(Person::INTEREST_LEVELS)
            ->map(fn (string $level) => [
                'level' => $level,
                'count' => (clone $baseQuery)->whereHas('recruitingProfile', fn (Builder $query) => $query->where('engagement_stage', Person::stageFromInterestLevel($level)))->count(),
            ]);

        $people = $this->applySort($this->applyFilters((clone $baseQuery), $data['filters']), $data['sort'], $data['sortableColumns'])
            ->with(['recruitedChurch', 'personRoles', 'recruitingProfile.recruitedChurch'])
            ->paginate($data['perPage'])
            ->withQueryString();

        return view('recruiting.index', array_merge($data, [
            'pipeline' => $pipeline,
            'people' => $people,
            'stats' => [
                'recruiting_people' => (clone $baseQuery)->count(),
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
        return view('recruiting._filters-drawer', array_merge($this->tableState($request), $this->filterOptions()));
    }

    public function bulkEmails(Request $request): JsonResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $excludedIds = $this->selectedIds($request, 'exclude_ids');

        $emails = $this->applyFilters(Person::query()->whereHas('recruitingProfile'), $filters)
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
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()
            ->whereHas('recruitingProfile')
            ->with(['recruitedChurch', 'recruitingProfile.recruitedChurch']);

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            $query->whereKey($ids->all());
        }

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');

            fputcsv($output, ['Name', 'Stage', 'Recruited Church', 'HS Grad', 'Origin', 'Majors', 'Email', 'Phone', 'Last Activity', 'Updated']);

            $query->orderBy('last_name')->orderBy('first_name')->chunk(500, function ($people) use ($output) {
                foreach ($people as $person) {
                    fputcsv($output, [
                        $person->full_name,
                        $person->effectiveInterestLevel(),
                        ($person->recruitedChurch ?: $person->recruitingProfile?->recruitedChurch)?->display_name,
                        $person->effectiveHsGradYear(),
                        $person->effectiveOrigin() ? str($person->effectiveOrigin())->replace('_', ' ')->title()->toString() : '',
                        collect($person->effectiveMajorsOfInterest())->join(', '),
                        $person->email,
                        $person->formatted_phone,
                        $person->last_activity_date?->toDateString(),
                        $person->updated_at?->toDateString(),
                    ]);
                }
            });

            fclose($output);
        }, 'recruiting-export-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function tableState(Request $request): array
    {
        $resource = 'recruiting';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->recruitingColumns();
        $defaultColumns = ['name', 'stage', 'recruited_church', 'hs_grad_year', 'origin', 'majors', 'email', 'phone'];
        $sortableColumns = $this->recruitingSortableColumns();
        $filters = $this->resolveFilters($request, $this->filterDefaults(), $currentView);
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
            'sortableColumns' => $sortableColumns,
            'sort' => $this->resolveSort($request, $sortableColumns, 'created_at', 'desc', $currentView),
            'density' => $this->resolveTableDensity($request, $resource),
            'densityCookieName' => $this->tableDensityCookieName($request, $resource),
            'savedViews' => $this->savedViewsFor($request, $resource),
            'currentView' => $currentView,
            'systemViews' => $this->recruitingSystemViews(),
            'selectedChurches' => $this->selectedFilterChurches($filters),
        ];
    }

    protected function filterOptions(): array
    {
        return [
            'hsGradYears' => Person::query()
                ->join('recruiting_profiles', 'recruiting_profiles.person_id', '=', 'people.id')
                ->whereNotNull('recruiting_profiles.hs_grad_year')
                ->distinct()
                ->orderBy('recruiting_profiles.hs_grad_year')
                ->pluck('recruiting_profiles.hs_grad_year'),
            'origins' => Person::ORIGINS,
            'majors' => Person::MAJORS_OF_INTEREST,
        ];
    }

    protected function filterDefaults(): array
    {
        return [
            'search' => '',
            'interest_level' => '',
            'recruited_church_id' => '',
            'hs_grad_year' => '',
            'origin' => '',
            'major' => '',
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
        $ids = collect([$filters['recruited_church_id']])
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

    protected function recruitingColumns(): array
    {
        return [
            'name' => 'Name',
            'stage' => 'Stage',
            'recruited_church' => 'Recruited Church',
            'hs_grad_year' => 'HS Grad',
            'origin' => 'Origin',
            'majors' => 'Majors',
            'email' => 'Email',
            'phone' => 'Phone',
            'last_activity_date' => 'Last Activity',
            'updated_at' => 'Updated',
        ];
    }

    protected function recruitingSortableColumns(): array
    {
        return [
            'name' => fn (Builder $query, string $direction) => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction),
            'stage' => fn (Builder $query, string $direction) => $query
                ->leftJoin('recruiting_profiles as sort_recruiting_profiles', 'sort_recruiting_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_recruiting_profiles.engagement_stage', $direction),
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
            'last_activity_date' => 'last_activity_date',
            'updated_at' => 'updated_at',
            'created_at' => 'created_at',
        ];
    }

    protected function recruitingSystemViews(): array
    {
        return [
            ['name' => 'All prospects', 'url' => route('recruiting.index')],
            ['name' => 'Aware', 'url' => route('recruiting.index', ['interest_level' => 'Aware'])],
            ['name' => 'Engaged', 'url' => route('recruiting.index', ['interest_level' => 'Engaged'])],
            ['name' => 'Committed', 'url' => route('recruiting.index', ['interest_level' => 'Committed'])],
        ];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $phoneTerm = PhoneNumber::normalizeUs($filters['search']);

                $query->where(function (Builder $searchQuery) use ($term, $phoneTerm) {
                    $searchQuery
                        ->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term);

                    if ($phoneTerm) {
                        $searchQuery->orWhere('phone', 'like', '%'.$phoneTerm.'%');
                    }
                });
            })
            ->when($filters['interest_level'] !== '', fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->where('engagement_stage', Person::stageFromInterestLevel($filters['interest_level']))))
            ->when($filters['recruited_church_id'] !== '', fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->where('recruited_church_id', $filters['recruited_church_id'])))
            ->when($filters['hs_grad_year'] !== '', fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->where('hs_grad_year', $filters['hs_grad_year'])))
            ->when($filters['origin'] !== '', fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->where('origin', $filters['origin'])))
            ->when($filters['major'] !== '', fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->whereJsonContains('majors_of_interest', $filters['major'])));
    }
}
