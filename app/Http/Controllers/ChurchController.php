<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ChurchController extends Controller
{
    public function index(Request $request): View
    {
        $resource = 'churches';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->churchColumns();
        $defaultColumns = ['name', 'pastor', 'location', 'email', 'phone', 'christian_school', 'home_people_count'];
        $sortableColumns = $this->churchSortableColumns();

        $filters = $this->resolveFilters($request, $this->churchFilterDefaults(), $currentView);
        $selectedColumns = $this->resolveColumns($request, $availableColumns, $defaultColumns, $currentView);
        $sort = $this->resolveSort($request, $sortableColumns, 'created_at', 'desc', $currentView);

        $query = Church::query()->withCount('homePeople');

        return view('churches.index', [
            'churches' => $this->applySort($this->applyIndexFilters($query, $filters), $sort, $sortableColumns)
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
            'systemViews' => $this->churchSystemViews(),
            'states' => Church::query()
                ->whereNotNull('address_state')
                ->where('address_state', '!=', '')
                ->distinct()
                ->orderBy('address_state')
                ->pluck('address_state'),
            'cities' => Church::query()
                ->whereNotNull('address_city')
                ->where('address_city', '!=', '')
                ->distinct()
                ->orderBy('address_city')
                ->pluck('address_city'),
        ]);
    }

    public function bulkEmails(Request $request): JsonResponse
    {
        $filters = $this->resolveFilters($request, $this->churchFilterDefaults());
        $excludedIds = $this->selectedIds($request, 'exclude_ids');

        $emails = $this->applyIndexFilters(Church::query(), $filters)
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
        $filters = $this->resolveFilters($request, $this->churchFilterDefaults());
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Church::query()->withCount('homePeople');

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyIndexFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            $query->whereKey($ids->all());
        }

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');

            fputcsv($output, ['Name', 'Pastor', 'Email', 'Phone', 'Street', 'City', 'State', 'Zip', 'Christian School', 'Home People', 'Updated']);

            $query->orderBy('name')->chunk(500, function ($churches) use ($output) {
                foreach ($churches as $church) {
                    fputcsv($output, [
                        $church->display_name,
                        $church->pastor,
                        $church->email,
                        $church->formatted_phone,
                        $church->address_street,
                        $church->address_city,
                        $church->address_state,
                        $church->address_zip,
                        $church->has_christian_school ? 'Yes' : 'No',
                        $church->home_people_count,
                        $church->updated_at?->toDateString(),
                    ]);
                }
            });

            fclose($output);
        }, 'churches-export-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function churchFilterDefaults(): array
    {
        return [
            'search' => '',
            'state' => '',
            'city' => '',
            'has_christian_school' => '',
            'has_pastor' => '',
            'has_people' => '',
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

    protected function churchColumns(): array
    {
        return [
            'name' => 'Name',
            'pastor' => 'Pastor',
            'location' => 'Location',
            'email' => 'Email',
            'phone' => 'Phone',
            'christian_school' => 'Christian School',
            'home_people_count' => 'Home People',
            'updated_at' => 'Updated',
        ];
    }

    protected function churchSortableColumns(): array
    {
        return [
            'name' => 'name',
            'pastor' => 'pastor',
            'location' => ['address_state', 'address_city', 'name'],
            'email' => 'email',
            'phone' => 'phone',
            'christian_school' => 'has_christian_school',
            'home_people_count' => 'home_people_count',
            'updated_at' => 'updated_at',
            'created_at' => 'created_at',
        ];
    }

    protected function churchSystemViews(): array
    {
        return [
            ['name' => 'All churches', 'url' => route('churches.index')],
            ['name' => 'Missing pastor', 'url' => route('churches.index', ['has_pastor' => 'no'])],
            ['name' => 'With Christian school', 'url' => route('churches.index', ['has_christian_school' => 'yes'])],
            ['name' => 'No linked people', 'url' => route('churches.index', ['has_people' => 'no'])],
        ];
    }

    public function create(): View
    {
        return view('churches.create', $this->createData());
    }

    public function drawerCreate(): View
    {
        return view('churches._drawer-create', $this->createData());
    }

    protected function createData(): array
    {
        return [
            'church' => new Church,
        ];
    }

    public function store(Request $request): RedirectResponse|Response
    {
        try {
            $church = Church::create($this->validatedData($request));
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('churches._drawer-create', array_merge($this->createData(), [
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ])), 422);
            }

            throw $exception;
        }

        if ($this->isHtmx($request)) {
            return response()->view('churches._drawer', [
                'church' => $this->loadChurchForDrawer($church->fresh()),
            ]);
        }

        return redirect()->route('churches.show', $church)
            ->with('status', 'Church created successfully.');
    }

    public function show(Church $church): View
    {
        return view('churches.show', [
            'church' => $church->load([
                'homePeople' => fn ($query) => $query->with('personRoles')->orderBy('last_name')->orderBy('first_name'),
            ]),
        ]);
    }

    public function drawer(Church $church): View
    {
        return view('churches._drawer', [
            'church' => $this->loadChurchForDrawer($church),
        ]);
    }

    public function drawerEdit(Church $church): View
    {
        return view('churches._drawer-edit', [
            'church' => $church,
        ]);
    }

    public function edit(Church $church): View
    {
        return view('churches.edit', [
            'church' => $church,
        ]);
    }

    public function update(Request $request, Church $church): RedirectResponse|Response
    {
        try {
            $church->update($this->validatedData($request));
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('churches._drawer-edit', [
                    'church' => $church,
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ]), 422);
            }

            throw $exception;
        }

        if ($this->isHtmx($request)) {
            return response()->view('churches._drawer', [
                'church' => $this->loadChurchForDrawer($church->fresh()),
            ]);
        }

        return redirect()->route('churches.show', $church)
            ->with('status', 'Church updated successfully.');
    }

    public function destroy(Church $church): RedirectResponse
    {
        $church->delete();

        return redirect()->route('churches.index')
            ->with('status', 'Church deleted successfully.');
    }

    protected function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'pastor' => ['nullable', 'string', 'max:255'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            'address_state' => ['nullable', 'string', 'size:2'],
            'address_zip' => ['nullable', 'string', 'max:20'],
            'phone' => [
                'nullable',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $isInternational = $request->boolean('phone_international');

                    if ($isInternational && ! PhoneNumber::isValidInternationalNumber($value)) {
                        $fail('The phone number must include a valid country code and no more than 15 digits.');
                    }

                    if (! $isInternational && ! PhoneNumber::isValidUsNumber($value)) {
                        $fail('The phone number must be a 10-digit US number.');
                    }
                },
            ],
            'phone_international' => ['nullable', 'boolean'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'has_christian_school' => ['nullable', 'boolean'],
        ]);

        $validated['has_christian_school'] = (bool) ($validated['has_christian_school'] ?? false);

        if (array_key_exists('phone', $validated)) {
            $validated['phone'] = PhoneNumber::normalize($validated['phone'], (bool) ($validated['phone_international'] ?? false));
        }

        unset($validated['phone_international']);

        return $validated;
    }

    protected function loadChurchForDrawer(Church $church): Church
    {
        $church->loadCount(['homePeople', 'recruitedPeople']);

        $church->setRelation('homePeople', $church->homePeople()
            ->with('personRoles')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(12)
            ->get());

        $church->setRelation('recruitedPeople', $church->recruitedPeople()
            ->with(['personRoles', 'recruitingProfile'])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(12)
            ->get());

        return $church;
    }

    protected function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }

    protected function applyIndexFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $phoneTerm = PhoneNumber::normalizeUs($filters['search']);

                $query->where(function (Builder $searchQuery) use ($term, $phoneTerm) {
                    $searchQuery
                        ->where('name', 'like', $term)
                        ->orWhere('pastor', 'like', $term)
                        ->orWhere('address_city', 'like', $term)
                        ->orWhere('address_state', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term);

                    if ($phoneTerm) {
                        $searchQuery->orWhere('phone', 'like', '%'.$phoneTerm.'%');
                    }
                });
            })
            ->when($filters['state'] !== '', fn (Builder $query) => $query->where('address_state', $filters['state']))
            ->when($filters['city'] !== '', fn (Builder $query) => $query->where('address_city', $filters['city']))
            ->when($filters['has_christian_school'] !== '', fn (Builder $query) => $query->where('has_christian_school', $filters['has_christian_school'] === 'yes'))
            ->when($filters['has_pastor'] !== '', function (Builder $query) use ($filters) {
                $filters['has_pastor'] === 'yes'
                    ? $query->whereNotNull('pastor')->where('pastor', '!=', '')
                    : $query->where(function (Builder $pastorQuery) {
                        $pastorQuery->whereNull('pastor')->orWhere('pastor', '');
                    });
            })
            ->when($filters['has_people'] !== '', function (Builder $query) use ($filters) {
                $filters['has_people'] === 'yes'
                    ? $query->has('homePeople')
                    : $query->doesntHave('homePeople');
            });
    }
}
