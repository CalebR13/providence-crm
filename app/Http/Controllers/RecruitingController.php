<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Church;
use App\Models\Person;
use App\Models\Tag;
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
            ->with(['recruitedChurch', 'personRoles', 'recruitingProfile.recruitedChurch', 'tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status')])
            ->paginate($data['perPage'])
            ->withQueryString();

        return view('recruiting.index', array_merge($data, $this->filterOptions(), [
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
            'tagOptions' => Tag::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name']),
        ];
    }

    protected function filterDefaults(): array
    {
        return [
            'search' => '',
            'interest_level' => '',
            'recruited_church_id' => '',
            'hs_grad_year' => '',
            'grade_min' => '',
            'grade_max' => '',
            'age_min' => '',
            'age_max' => '',
            'gender' => '',
            'origin' => '',
            'major' => '',
            'majors' => [],
            'tag_ids' => [],
            'has_email' => '',
            'has_phone' => '',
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
            'grade' => 'Grade',
            'gender' => 'Gender',
            'origin' => 'Origin',
            'majors' => 'Majors',
            'tags' => 'Tags',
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
                        ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$term])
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
            ->when($this->hasGradeRange($filters), fn (Builder $query) => $this->applyGradeRangeFilter($query, $filters))
            ->when($this->hasAgeRange($filters), fn (Builder $query) => $this->applyAgeRangeFilter($query, $filters))
            ->when($filters['gender'] !== '', fn (Builder $query) => $query->where('gender', $filters['gender']))
            ->when($filters['tag_ids'] !== [], fn (Builder $query) => $query->whereHas('tags', fn (Builder $tagQuery) => $tagQuery->active()->whereIn('tags.id', collect($filters['tag_ids'])->map(fn (mixed $id) => (int) $id)->filter()->all())))
            ->when($filters['origin'] !== '', fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->where('origin', $filters['origin'])))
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
            });
    }

    protected function selectedMajorFilters(array $filters): Collection
    {
        return collect($filters['majors'])
            ->push($filters['major'])
            ->filter()
            ->unique()
            ->values();
    }

    protected function hasGradeRange(array $filters): bool
    {
        return $this->positiveInteger($filters['grade_min']) !== null || $this->positiveInteger($filters['grade_max']) !== null;
    }

    protected function applyGradeRangeFilter(Builder $query, array $filters): Builder
    {
        $min = max(1, min(12, $this->positiveInteger($filters['grade_min']) ?? 1));
        $max = max(1, min(12, $this->positiveInteger($filters['grade_max']) ?? 12));

        if ($min > $max) {
            [$min, $max] = [$max, $min];
        }

        $schoolYearEnd = $this->schoolYearEnd();
        $minGradYear = $schoolYearEnd + 12 - $max;
        $maxGradYear = $schoolYearEnd + 12 - $min;

        return $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->whereBetween('hs_grad_year', [$minGradYear, $maxGradYear]));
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

    protected function schoolYearEnd(): int
    {
        [$startMonth, $startDay] = array_map('intval', explode('-', AppSetting::schoolYearStartsOn()));
        $today = now();

        return $today->copy()->month($startMonth)->day($startDay)->startOfDay()->lte($today)
            ? $today->year + 1
            : $today->year;
    }
}
