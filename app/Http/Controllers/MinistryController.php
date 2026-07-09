<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use App\Models\Tag;
use App\Support\PhoneNumber;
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
                'homeChurch:id,name,address_street,address_city,address_state,address_zip',
                'ministryProfile:id,person_id,primary_role',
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

        return view('segments.ministry.index', array_merge($data, [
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

    public function bulkEmails(Request $request): JsonResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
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
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()
            ->whereHas('ministryProfile')
            ->with(['homeChurch', 'ministryProfile', 'tags' => fn ($query) => $query->active()]);

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            $query->whereKey($ids->all());
        }

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');

            fputcsv($output, ['Name', 'Church', 'Ministry Role', 'Tags', 'Email', 'Phone', 'Updated']);

            $query->orderBy('last_name')->orderBy('first_name')->chunk(500, function ($people) use ($output) {
                foreach ($people as $person) {
                    fputcsv($output, [
                        $person->full_name,
                        $person->homeChurch?->display_name,
                        $person->ministry_role_label,
                        $person->tags->pluck('name')->join(', '),
                        $person->email,
                        $person->formatted_phone,
                        $person->updated_at?->toDateString(),
                    ]);
                }
            });

            fclose($output);
        }, 'ministry-export-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function bulkApplyTag(Request $request): RedirectResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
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

        $tag = Tag::query()->active()->findOrFail((int) $validated['bulk_tag_id']);
        $updated = $this->applyBulkTagToPeople($query, $tag);

        return back()->with('status', $this->bulkApplyTagStatus($tag, $updated));
    }

    protected function tableState(Request $request): array
    {
        $resource = 'ministry';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->ministryColumns();
        $defaultColumns = ['name', 'home_church', 'ministry_role', 'tags', 'phone', 'email'];
        $sortableColumns = $this->ministrySortableColumns();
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
            'sort' => $this->resolveSort($request, $sortableColumns, 'name', 'asc', $currentView),
            'density' => $this->resolveTableDensity($request, $resource),
            'densityCookieName' => $this->tableDensityCookieName($request, $resource),
            'savedViews' => $this->savedViewsFor($request, $resource),
            'currentView' => $currentView,
            'systemViews' => $this->ministrySystemViews(),
            'selectedChurches' => $this->selectedFilterChurches($filters),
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
            'ministry_role' => '',
            'home_church_id' => '',
            'missing_home_church' => '',
            'missing_contact' => '',
            'tag_ids' => [],
        ];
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
        $ids = collect([$filters['home_church_id']])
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
            ->when($filters['ministry_role'] !== '', fn (Builder $query) => $query->whereHas('ministryProfile', fn (Builder $profileQuery) => $profileQuery->where('primary_role', $filters['ministry_role'])))
            ->when($filters['home_church_id'] !== '', fn (Builder $query) => $query->where('home_church_id', $filters['home_church_id']))
            ->when($filters['tag_ids'] !== [], fn (Builder $query) => $query->whereHas('tags', fn (Builder $tagQuery) => $tagQuery->active()->whereIn('tags.id', collect($filters['tag_ids'])->map(fn (mixed $id) => (int) $id)->filter()->all())))
            ->when($filters['missing_home_church'] === 'yes', fn (Builder $query) => $query->whereNull('home_church_id'))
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
}
