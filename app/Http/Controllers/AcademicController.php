<?php

namespace App\Http\Controllers;

use App\Models\AcademicProfile;
use App\Models\Church;
use App\Models\EmailBroadcast;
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

class AcademicController extends Controller
{
    public function index(Request $request): View
    {
        $data = $this->tableState($request);
        $baseQuery = Person::query()->whereHas('academicProfile', fn (Builder $query) => $query->active());

        $people = $this->applySort($this->applyFilters((clone $baseQuery), $data['filters']), $data['sort'], $data['sortableColumns'])
            ->with([
                'homeChurch:id,name,senior_pastor_id,address_street,address_city,address_state,address_zip',
                'homeChurch.seniorPastor:id,first_name,last_name',
                'academicProfile:id,person_id,student_status,pbc_grad_year,major_studied,completion_status',
                'academicProfile.tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status'),
                'tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status'),
            ])
            ->paginate($data['perPage'])
            ->withQueryString();

        return view('segments.academic.index', array_merge($data, $this->filterOptions(), $this->campaignEnrollmentOptions($request), [
            'people' => $people,
            'statusCounts' => collect(Person::STUDENT_STATUS_LABELS)
                ->map(fn (string $label, string $status) => [
                    'status' => $status,
                    'label' => $label,
                    'count' => (clone $baseQuery)->whereHas('academicProfile', fn (Builder $query) => $query->where('student_status', $status))->count(),
                    'href' => route('segments.academic.index', array_filter(array_merge($request->except(['page', 'student_status']), ['student_statuses' => [$status]]))),
                ])
                ->filter(fn (array $status) => $status['count'] > 0)
                ->values(),
            'stats' => [
                'academic_people' => (clone $baseQuery)->count(),
                'current_students' => (clone $baseQuery)->whereHas('academicProfile', fn (Builder $query) => $query->where('student_status', 'current_student'))->count(),
                'applications' => (clone $baseQuery)->whereHas('academicProfile', fn (Builder $query) => $query->where('student_status', 'application_submitted'))->count(),
                'alumni' => (clone $baseQuery)->whereHas('academicProfile', fn (Builder $query) => $query->where('student_status', 'alumni'))->count(),
                'missing_completion' => (clone $baseQuery)->whereHas('academicProfile', fn (Builder $query) => $query->whereNull('completion_status')->orWhere('completion_status', ''))->count(),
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
        return view('segments.academic._filters-drawer', array_merge($this->tableState($request), $this->filterOptions()));
    }

    public function bulkEmails(Request $request): JsonResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $excludedIds = $this->selectedIds($request, 'exclude_ids');

        $emails = $this->applyFilters(Person::query()->whereHas('academicProfile', fn (Builder $query) => $query->active()), $filters)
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
        $exportColumns = $this->resolveExportColumns($request, $this->academicExportColumns(), ['name', 'student_status', 'pbc_grad_year', 'major_studied', 'completion_status', 'home_church', 'email', 'phone']);
        $query = Person::query()
            ->whereHas('academicProfile', fn (Builder $query) => $query->active())
            ->with(['homeChurch', 'academicProfile.tags' => fn ($query) => $query->active(), 'externalReferences', 'tags' => fn ($query) => $query->active()]);

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            $query->whereKey($ids->all());
        }

        return $this->streamCsvExport(
            $query,
            $exportColumns,
            'academic-export-'.now()->format('Y-m-d-His').'.csv',
            fn (Builder $query) => $query->orderBy('last_name')->orderBy('first_name')
        );
    }

    public function bulkBroadcast(Request $request): RedirectResponse
    {
        $filters = $this->resolveAcademicFilters($request);
        $query = $this->bulkSelectionQuery(
            $request,
            Person::query()->whereHas('academicProfile', fn (Builder $query) => $query->active()),
            fn (Builder $query) => $this->applyFilters($query, $filters),
        );

        return $this->startBroadcast($request, EmailBroadcast::SOURCE_ACADEMIC, $this->bulkBroadcastSummary($request), $query);
    }

    public function bulkApplyTag(Request $request): RedirectResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $validated = $this->validateBulkApplyTagRequest($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->whereHas('academicProfile', fn (Builder $query) => $query->active());

        if ($validated['selection_mode'] === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            if ($ids->isEmpty()) {
                return back()->withErrors(['selection' => 'Select at least one academic person.']);
            }

            $query->whereKey($ids->all());
        }

        $tag = Tag::query()->active()->forScope(Tag::SCOPE_ACADEMIC)->findOrFail((int) $validated['bulk_tag_id']);
        $updated = $this->applyBulkTagToProfiles($query, $tag, AcademicProfile::class, $request->user());

        return back()->with('status', $this->bulkApplyTagStatus($tag, $updated));
    }

    public function bulkCampaign(Request $request, CampaignEnrollmentService $service): RedirectResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->whereHas('academicProfile', fn (Builder $query) => $query->active());

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            abort_if($ids->isEmpty(), 422, 'Select at least one academic person.');
            $query->whereKey($ids->all());
        }

        return $this->enrollPeopleInCampaign($request, $query, $service);
    }

    protected function tableState(Request $request): array
    {
        $resource = 'academic';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->academicColumns();
        $defaultColumns = ['name', 'student_status', 'pbc_grad_year', 'major_studied', 'completion_status', 'home_church', 'email', 'phone'];
        $sortableColumns = $this->academicSortableColumns();
        $filters = $this->resolveAcademicFilters($request, $currentView);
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
            'exportColumns' => $this->exportColumnOptions($this->academicExportColumns()),
            'sortableColumns' => $sortableColumns,
            'sort' => $this->resolveSort($request, $sortableColumns, 'name', 'asc', $currentView),
            'density' => $this->resolveTableDensity($request, $resource),
            'densityCookieName' => $this->tableDensityCookieName($request, $resource),
            'savedViews' => $this->savedViewsFor($request, $resource),
            'currentView' => $currentView,
            'systemViews' => $this->academicSystemViews(),
            'selectedChurches' => $this->selectedFilterChurches($filters),
            'tagOptions' => Tag::query()
                ->active()
                ->forScope(Tag::SCOPE_ACADEMIC)
                ->orderBy('name')
                ->get(['id', 'name']),
        ];
    }

    protected function resolveAcademicFilters(Request $request, mixed $view = null): array
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults(), $view);
        $filters['student_statuses'] = $this->normalizedStringSet($filters['student_statuses'], array_keys(Person::STUDENT_STATUS_LABELS));
        $filters['completion_status'] = in_array($filters['completion_status'], Person::COMPLETION_STATUSES, true) ? $filters['completion_status'] : '';
        $filters['major_studied'] = in_array($filters['major_studied'], Person::MAJORS_OF_INTEREST, true) ? $filters['major_studied'] : '';
        $filters['pbc_grad_year'] = $this->positiveInteger($filters['pbc_grad_year']) ?: '';
        $filters['home_church_id'] = $this->positiveInteger($filters['home_church_id']) ?: '';
        $filters['age_min'] = $this->positiveInteger($filters['age_min']) ?: '';
        $filters['age_max'] = $this->positiveInteger($filters['age_max']) ?: '';
        $filters['gender'] = in_array($filters['gender'], Person::GENDERS, true) ? $filters['gender'] : '';
        $filters['has_email'] = in_array($filters['has_email'], ['yes', 'no'], true) ? $filters['has_email'] : '';
        $filters['has_phone'] = in_array($filters['has_phone'], ['yes', 'no'], true) ? $filters['has_phone'] : '';
        $filters['missing_completion'] = $filters['missing_completion'] === 'yes' ? 'yes' : '';

        return $filters;
    }

    protected function filterOptions(): array
    {
        return [
            'studentStatusOptions' => Person::STUDENT_STATUS_LABELS,
            'completionStatusOptions' => Person::COMPLETION_STATUSES,
            'majorOptions' => Person::MAJORS_OF_INTEREST,
            'pbcGradYears' => Person::query()
                ->join('academic_profiles', 'academic_profiles.person_id', '=', 'people.id')
                ->whereNull('academic_profiles.inactive_at')
                ->whereNotNull('academic_profiles.pbc_grad_year')
                ->distinct()
                ->orderByDesc('academic_profiles.pbc_grad_year')
                ->pluck('academic_profiles.pbc_grad_year'),
        ];
    }

    protected function filterDefaults(): array
    {
        return [
            'search' => '',
            'student_statuses' => [],
            'completion_status' => '',
            'missing_completion' => '',
            'pbc_grad_year' => '',
            'major_studied' => '',
            'home_church_id' => '',
            'age_min' => '',
            'age_max' => '',
            'gender' => '',
            'tag_ids' => [],
            'has_email' => '',
            'has_phone' => '',
        ];
    }

    protected function academicColumns(): array
    {
        return [
            'name' => 'Name',
            'student_status' => 'Student Status',
            'pbc_grad_year' => 'PBC Grad',
            'major_studied' => 'Major',
            'completion_status' => 'Completion',
            'home_church' => 'Church',
            'church_address' => 'Church Address',
            'personal_address' => 'Personal Address',
            'age' => 'Age',
            'gender' => 'Gender',
            'tags' => 'Tags',
            'email' => 'Email',
            'phone' => 'Phone',
            'last_contacted_at' => 'Last Contacted',
            'last_engagement_at' => 'Last Engagement',
            'updated_at' => 'Updated',
        ];
    }

    protected function academicExportColumns(): array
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
            'Academic' => [
                'student_status' => ['label' => 'Student Status', 'value' => fn (Person $person) => Person::studentStatusLabel($person->effectiveStudentStatus(), '')],
                'pbc_grad_year' => ['label' => 'PBC Grad', 'value' => fn (Person $person) => $person->effectivePbcGradYear()],
                'major_studied' => ['label' => 'Major Studied', 'value' => fn (Person $person) => $person->effectiveMajorStudied()],
                'completion_status' => ['label' => 'Completion Status', 'value' => fn (Person $person) => $this->csvTitle($person->effectiveCompletionStatus())],
                'tags' => ['label' => 'Tags', 'value' => fn (Person $person) => $person->academicProfile?->tags?->pluck('name')->join(', ')],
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

    protected function academicSortableColumns(): array
    {
        return [
            'name' => fn (Builder $query, string $direction) => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction),
            'student_status' => fn (Builder $query, string $direction) => $query
                ->leftJoin('academic_profiles as sort_academic_profiles', 'sort_academic_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_academic_profiles.student_status', $direction),
            'pbc_grad_year' => fn (Builder $query, string $direction) => $query
                ->leftJoin('academic_profiles as sort_academic_profiles', 'sort_academic_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_academic_profiles.pbc_grad_year', $direction),
            'major_studied' => fn (Builder $query, string $direction) => $query
                ->leftJoin('academic_profiles as sort_academic_profiles', 'sort_academic_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_academic_profiles.major_studied', $direction),
            'completion_status' => fn (Builder $query, string $direction) => $query
                ->leftJoin('academic_profiles as sort_academic_profiles', 'sort_academic_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_academic_profiles.completion_status', $direction),
            'home_church' => fn (Builder $query, string $direction) => $query
                ->leftJoin('churches as sort_home_churches', 'sort_home_churches.id', '=', 'people.home_church_id')
                ->select('people.*')
                ->orderBy('sort_home_churches.name', $direction),
            'age' => fn (Builder $query, string $direction) => $query
                ->orderByRaw('case when birthday is null then 1 else 0 end')
                ->orderBy('birthday', $direction === 'asc' ? 'desc' : 'asc'),
            'gender' => 'gender',
            'email' => 'email',
            'phone' => 'phone',
            'last_contacted_at' => 'last_contacted_at',
            'last_engagement_at' => 'last_engagement_at',
            'updated_at' => 'updated_at',
            'created_at' => 'created_at',
        ];
    }

    protected function academicSystemViews(): array
    {
        return [
            ['name' => 'All students', 'url' => route('segments.academic.index')],
            ['name' => 'Current students', 'url' => route('segments.academic.index', ['student_statuses' => ['current_student']])],
            ['name' => 'Onboarding', 'url' => route('segments.academic.index', ['student_statuses' => ['application_submitted']])],
            ['name' => 'Alumni', 'url' => route('segments.academic.index', ['student_statuses' => ['alumni']])],
            ['name' => 'Missing completion', 'url' => route('segments.academic.index', ['missing_completion' => 'yes'])],
            ['name' => 'Missing contact', 'url' => route('segments.academic.index', ['has_email' => 'no', 'has_phone' => 'no'])],
        ];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $query->searchNameContact($filters['search']);
            })
            ->when($filters['student_statuses'] !== [], fn (Builder $query) => $query->whereHas('academicProfile', fn (Builder $profileQuery) => $profileQuery->whereIn('student_status', $filters['student_statuses'])))
            ->when($filters['completion_status'] !== '', fn (Builder $query) => $query->whereHas('academicProfile', fn (Builder $profileQuery) => $profileQuery->where('completion_status', $filters['completion_status'])))
            ->when($filters['missing_completion'] === 'yes', fn (Builder $query) => $query->whereHas('academicProfile', fn (Builder $profileQuery) => $profileQuery->whereNull('completion_status')->orWhere('completion_status', '')))
            ->when($filters['pbc_grad_year'] !== '', fn (Builder $query) => $query->whereHas('academicProfile', fn (Builder $profileQuery) => $profileQuery->where('pbc_grad_year', $filters['pbc_grad_year'])))
            ->when($filters['major_studied'] !== '', fn (Builder $query) => $query->whereHas('academicProfile', fn (Builder $profileQuery) => $profileQuery->where('major_studied', $filters['major_studied'])))
            ->when($filters['home_church_id'] !== '', fn (Builder $query) => $query->where('home_church_id', $filters['home_church_id']))
            ->when($this->hasAgeRange($filters), fn (Builder $query) => $this->applyAgeRangeFilter($query, $filters))
            ->when($filters['gender'] !== '', fn (Builder $query) => $query->where('gender', $filters['gender']))
            ->when($filters['tag_ids'] !== [], fn (Builder $query) => $query->whereHas('academicProfile.tags', fn (Builder $tagQuery) => $tagQuery->active()->forScope(Tag::SCOPE_ACADEMIC)->whereIn('tags.id', collect($filters['tag_ids'])->map(fn (mixed $id) => (int) $id)->filter()->all())))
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

    protected function normalizedStringSet(mixed $values, array $allowed): array
    {
        return collect((array) $values)
            ->map(fn (mixed $value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '' && in_array($value, $allowed, true))
            ->unique()
            ->values()
            ->all();
    }
}
