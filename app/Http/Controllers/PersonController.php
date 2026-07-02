<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PersonController extends Controller
{
    public function index(Request $request): View
    {
        $resource = 'people';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->peopleColumns();
        $defaultColumns = ['name', 'tags', 'providence_status', 'home_church', 'recruited_church', 'interest', 'email', 'phone'];
        $sortableColumns = $this->peopleSortableColumns();

        $filters = $this->resolveFilters($request, [
            'search' => '',
            'has_providence_profile' => '',
            'relationship_status' => '',
            'interest_level' => '',
            'ministry_role' => '',
            'home_church_id' => '',
            'recruited_church_id' => '',
            'hs_grad_year' => '',
            'pbc_grad_year' => '',
            'origin' => '',
            'has_email' => '',
            'has_phone' => '',
        ], $currentView);
        $selectedColumns = $this->resolveColumns($request, $availableColumns, $defaultColumns, $currentView);
        $sort = $this->resolveSort($request, $sortableColumns, 'created_at', 'desc', $currentView);

        $query = Person::query()->with([
            'homeChurch:id,name,address_city,address_state',
            'recruitedChurch:id,name,address_city,address_state',
            'personRoles:id,person_id,role',
            'providenceProfile:id,person_id,status',
            'prospectProfile:id,person_id,engagement_stage,hs_grad_year,origin,recruited_church_id',
            'studentProfile:id,person_id,student_status,pbc_grad_year',
            'ministryProfile:id,person_id,primary_role',
            'churchAffiliations:id,person_id,church_id,role,is_current,is_primary',
        ]);
        $selectedChurches = $this->selectedFilterChurches($filters);

        return view('people.index', [
            'people' => $this->applySort($this->applyIndexFilters($query, $filters), $sort, $sortableColumns)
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
            'systemViews' => $this->peopleSystemViews(),
            'selectedChurches' => $selectedChurches,
            'churchSearchUrl' => route('search.churches'),
            'relationshipStatuses' => collect(Person::RELATIONSHIP_STATUSES)
                ->reject(fn (string $status) => $status === 'never_attended')
                ->values()
                ->all(),
            'interestLevels' => Person::INTEREST_LEVELS,
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'origins' => Person::ORIGINS,
            'hsGradYears' => Person::query()
                ->join('prospect_profiles', 'prospect_profiles.person_id', '=', 'people.id')
                ->whereNotNull('prospect_profiles.hs_grad_year')
                ->distinct()
                ->orderBy('prospect_profiles.hs_grad_year')
                ->pluck('prospect_profiles.hs_grad_year'),
            'pbcGradYears' => Person::query()
                ->join('student_profiles', 'student_profiles.person_id', '=', 'people.id')
                ->whereNotNull('student_profiles.pbc_grad_year')
                ->distinct()
                ->orderBy('student_profiles.pbc_grad_year')
                ->pluck('student_profiles.pbc_grad_year'),
        ]);
    }

    protected function selectedFilterChurches(array $filters)
    {
        $ids = collect([$filters['home_church_id'], $filters['recruited_church_id']])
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

    protected function peopleColumns(): array
    {
        return [
            'name' => 'Name',
            'tags' => 'Tags',
            'providence_status' => 'Providence Status',
            'ministry_role' => 'Ministry Role',
            'home_church' => 'Home Church',
            'recruited_church' => 'Recruited Church',
            'interest' => 'Interest',
            'email' => 'Email',
            'phone' => 'Phone',
            'hs_grad_year' => 'HS Grad',
            'pbc_grad_year' => 'PBC Grad',
            'origin' => 'Origin',
            'updated_at' => 'Updated',
        ];
    }

    protected function peopleSortableColumns(): array
    {
        return [
            'name' => fn (Builder $query, string $direction) => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction),
            'providence_status' => 'relationship_status',
            'ministry_role' => 'ministry_role',
            'interest' => 'interest_level',
            'email' => 'email',
            'phone' => 'phone',
            'hs_grad_year' => 'hs_grad_year',
            'pbc_grad_year' => 'pbc_grad_year',
            'origin' => 'origin',
            'updated_at' => 'updated_at',
            'created_at' => 'created_at',
        ];
    }

    protected function peopleSystemViews(): array
    {
        return [
            ['name' => 'All people', 'url' => route('people.index')],
            ['name' => 'Prospects', 'url' => route('people.index', ['relationship_status' => 'prospect'])],
            ['name' => 'Providence contacts', 'url' => route('people.index', ['has_providence_profile' => 'yes'])],
            ['name' => 'Missing email', 'url' => route('people.index', ['has_email' => 'no'])],
            ['name' => 'Missing phone', 'url' => route('people.index', ['has_phone' => 'no'])],
        ];
    }

    public function create(): View
    {
        return view('people.create', [
            'person' => new Person(),
            'churches' => Church::orderBy('name')->get(),
            'peopleOptions' => Person::with(['homeChurch:id,name,pastor,address_city,address_state', 'recruitedChurch:id,name,pastor,address_city,address_state'])
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'home_church_id', 'recruited_church_id']),
            'genders' => Person::GENDERS,
            'relationshipStatuses' => Person::RELATIONSHIP_STATUSES,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'interestLevels' => Person::INTEREST_LEVELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $attributes = $this->validatedData($request);

        $person = Person::create($attributes);
        $person->syncFoundationFromLegacy();
        $person->refresh()->load(['providenceProfile', 'prospectProfile', 'studentProfile', 'ministryProfile', 'churchAffiliations']);
        $person->syncRoles($person->derivedRoles());

        return redirect()->route('people.show', $person)
            ->with('status', 'Person created successfully.');
    }

    public function show(Person $person): View
    {
        return view('people.show', [
            'person' => $person->load(['homeChurch', 'recruitedChurch', 'spouse', 'personRoles', 'providenceProfile', 'prospectProfile', 'studentProfile', 'ministryProfile', 'churchAffiliations']),
        ]);
    }

    public function drawer(Person $person): View
    {
        return view('people._drawer', [
            'person' => $this->loadPersonForDrawer($person),
        ]);
    }

    public function drawerEdit(Person $person): View
    {
        return view('people._drawer-edit', $this->drawerEditData($person));
    }

    public function edit(Person $person): View
    {
        return view('people.edit', [
            'person' => $person->load(['personRoles', 'providenceProfile', 'prospectProfile', 'studentProfile', 'ministryProfile', 'churchAffiliations']),
            'churches' => Church::orderBy('name')->get(),
            'peopleOptions' => Person::query()
                ->with(['homeChurch:id,name,pastor,address_city,address_state', 'recruitedChurch:id,name,pastor,address_city,address_state'])
                ->whereKeyNot($person->id)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'home_church_id', 'recruited_church_id']),
            'genders' => Person::GENDERS,
            'relationshipStatuses' => Person::RELATIONSHIP_STATUSES,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'interestLevels' => Person::INTEREST_LEVELS,
        ]);
    }

    public function update(Request $request, Person $person): RedirectResponse|Response
    {
        try {
            $attributes = $this->validatedData($request, $person);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('people._drawer-edit', array_merge($this->drawerEditData($person), [
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ])), 422);
            }

            throw $exception;
        }

        $person->update($attributes);
        $person->syncFoundationFromLegacy();
        $person->refresh()->load(['providenceProfile', 'prospectProfile', 'studentProfile', 'ministryProfile', 'churchAffiliations']);
        $person->syncRoles($person->derivedRoles());

        if ($this->isHtmx($request)) {
            return response()->view('people._drawer', [
                'person' => $this->loadPersonForDrawer($person->fresh()),
            ]);
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Person updated successfully.');
    }

    public function destroy(Person $person): RedirectResponse
    {
        $person->delete();

        return redirect()->route('people.index')
            ->with('status', 'Person deleted successfully.');
    }

    protected function validatedData(Request $request, ?Person $person = null): array
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'recruited_church_id' => ['nullable', 'exists:churches,id'],
            'home_church_id' => ['nullable', 'exists:churches,id'],
            'gender' => ['nullable', Rule::in(Person::GENDERS)],
            'birthday' => ['nullable', 'date'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            'address_state' => ['nullable', 'string', 'size:2'],
            'address_zip' => ['nullable', 'string', 'max:20'],
            'maiden_name' => ['nullable', 'string', 'max:255'],
            'spouse_name_unlisted' => ['nullable', 'string', 'max:255'],
            'spouse_id' => ['nullable', 'exists:people,id'],
            'hs_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
            'pbc_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
            'major_studied' => ['nullable', Rule::in(Person::MAJORS_OF_INTEREST)],
            'has_providence_profile' => ['nullable', 'boolean'],
            'ministry_role' => ['nullable', Rule::in(array_keys(Person::MINISTRY_ROLE_OPTIONS))],
            'relationship_status' => ['nullable', Rule::in(Person::RELATIONSHIP_STATUSES)],
            'completion_status' => ['nullable', Rule::in(Person::COMPLETION_STATUSES)],
            'origin' => ['nullable', Rule::in(Person::ORIGINS)],
            'mailing_list' => ['nullable', 'boolean'],
            'majors_of_interest' => ['nullable', 'array'],
            'majors_of_interest.*' => ['required', Rule::in(Person::MAJORS_OF_INTEREST)],
            'card_photo_url' => ['nullable', 'url', 'max:2048'],
            'submitted_by' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'interest_level' => [
                'nullable',
                Rule::in(Person::INTEREST_LEVELS),
            ],
        ]);

        foreach (['mailing_list', 'has_providence_profile'] as $booleanField) {
            if (array_key_exists($booleanField, $validated)) {
                $validated[$booleanField] = (bool) $validated[$booleanField];
            }
        }

        $validated['has_providence_profile'] = $validated['has_providence_profile'] ?? false;

        $validated['relationship_status'] = $this->resolveRelationshipStatus(
            $validated['has_providence_profile'],
            $validated['relationship_status'] ?? null,
            $person?->relationship_status,
        );

        if ($validated['has_providence_profile'] && in_array($validated['relationship_status'], ['prospect', 'applicant'], true) && empty($validated['recruited_church_id']) && ! empty($validated['home_church_id'])) {
            $validated['recruited_church_id'] = $validated['home_church_id'];
        }

        if ($validated['interest_level'] ?? null) {
            $validated['last_activity_date'] = now()->toDateString();
        }

        if (in_array($validated['relationship_status'], ['prospect', 'applicant', 'never_attended'], true)) {
            $validated['completion_status'] = null;
        }

        return $validated;
    }

    protected function loadPersonForDrawer(Person $person): Person
    {
        return $person->load(['homeChurch', 'recruitedChurch', 'spouse', 'personRoles', 'providenceProfile', 'prospectProfile', 'studentProfile', 'ministryProfile', 'churchAffiliations']);
    }

    protected function drawerEditData(Person $person): array
    {
        return [
            'person' => $person->load(['personRoles', 'providenceProfile', 'prospectProfile', 'studentProfile', 'ministryProfile', 'churchAffiliations']),
            'churches' => Church::orderBy('name')->get(),
            'peopleOptions' => Person::query()
                ->with(['homeChurch:id,name,pastor,address_city,address_state', 'recruitedChurch:id,name,pastor,address_city,address_state'])
                ->whereKeyNot($person->id)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'home_church_id', 'recruited_church_id']),
            'genders' => Person::GENDERS,
            'relationshipStatuses' => Person::RELATIONSHIP_STATUSES,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'interestLevels' => Person::INTEREST_LEVELS,
        ];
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

                $query->where(function (Builder $searchQuery) use ($term) {
                    $searchQuery
                        ->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$term])
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term);
                });
            })
            ->when($filters['has_providence_profile'] !== '', function (Builder $query) use ($filters) {
                $filters['has_providence_profile'] === 'yes'
                    ? $query->whereHas('providenceProfile')
                    : $query->doesntHave('providenceProfile');
            })
            ->when($filters['relationship_status'] !== '', fn (Builder $query) => $this->applyProfileStatusFilter($query, $filters['relationship_status']))
            ->when($filters['interest_level'] !== '', fn (Builder $query) => $query->whereHas('prospectProfile', fn (Builder $profileQuery) => $profileQuery->where('engagement_stage', Person::stageFromInterestLevel($filters['interest_level']))))
            ->when($filters['ministry_role'] !== '', function (Builder $query) use ($filters) {
                $query->where(function (Builder $roleQuery) use ($filters) {
                    $roleQuery
                        ->whereHas('ministryProfile', fn (Builder $profileQuery) => $profileQuery->where('primary_role', $filters['ministry_role']))
                        ->orWhereHas('churchAffiliations', fn (Builder $affiliationQuery) => $affiliationQuery
                            ->where('is_current', true)
                            ->where('is_primary', true)
                            ->where('role', $filters['ministry_role']));
                });
            })
            ->when($filters['home_church_id'] !== '', fn (Builder $query) => $query->where('home_church_id', $filters['home_church_id']))
            ->when($filters['recruited_church_id'] !== '', fn (Builder $query) => $query->whereHas('prospectProfile', fn (Builder $profileQuery) => $profileQuery->where('recruited_church_id', $filters['recruited_church_id'])))
            ->when($filters['hs_grad_year'] !== '', fn (Builder $query) => $query->whereHas('prospectProfile', fn (Builder $profileQuery) => $profileQuery->where('hs_grad_year', $filters['hs_grad_year'])))
            ->when($filters['pbc_grad_year'] !== '', fn (Builder $query) => $query->whereHas('studentProfile', fn (Builder $profileQuery) => $profileQuery->where('pbc_grad_year', $filters['pbc_grad_year'])))
            ->when($filters['origin'] !== '', fn (Builder $query) => $query->whereHas('prospectProfile', fn (Builder $profileQuery) => $profileQuery->where('origin', $filters['origin'])))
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

    protected function applyProfileStatusFilter(Builder $query, string $status): Builder
    {
        return match ($status) {
            'prospect', 'applicant', 'did_not_attend' => $query->whereHas('prospectProfile'),
            'current_student', 'alumni', 'former_student' => $query->whereHas('studentProfile', fn (Builder $profileQuery) => $profileQuery->where('student_status', $status)),
            default => $query->where('relationship_status', $status),
        };
    }

    protected function resolveRelationshipStatus(bool $hasProvidenceProfile, ?string $selectedStatus, ?string $currentStatus = null): string
    {
        if (! $hasProvidenceProfile) {
            return 'never_attended';
        }

        if ($selectedStatus !== null && $selectedStatus !== '') {
            return $selectedStatus;
        }

        if (in_array($currentStatus, Person::RELATIONSHIP_STATUSES, true) && $currentStatus !== 'never_attended') {
            return $currentStatus;
        }

        return 'prospect';
    }
}
