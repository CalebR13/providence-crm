<?php

namespace App\Http\Controllers;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\Church;
use App\Models\Person;
use App\Services\SeniorPastorAssignmentService;
use App\Support\ChurchTimeline;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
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

        $query = Church::query()
            ->with('seniorPastor:id,first_name,last_name,email,phone,mobile_phone,home_phone,preferred_phone_type')
            ->withCount(['homePeople' => fn (Builder $query) => $query->visibleToUser($request->user())]);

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
            'exportColumns' => $this->exportColumnOptions($this->churchExportColumns()),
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
        $exportColumns = $this->resolveExportColumns($request, $this->churchExportColumns(), ['name', 'pastor', 'location', 'email', 'phone', 'christian_school', 'home_people_count']);
        $query = Church::query()
            ->with(['externalReferences', 'seniorPastor:id,first_name,last_name,email,phone,mobile_phone,home_phone,preferred_phone_type'])
            ->withCount('homePeople');

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyIndexFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            $query->whereKey($ids->all());
        }

        return $this->streamCsvExport(
            $query,
            $exportColumns,
            'churches-export-'.now()->format('Y-m-d-His').'.csv',
            fn (Builder $query) => $query->orderBy('name')
        );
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
            'home_people_count' => 'People',
            'updated_at' => 'Updated',
        ];
    }

    protected function churchExportColumns(): array
    {
        return [
            'Identity' => [
                'id' => ['label' => 'ID', 'value' => fn (Church $church) => $church->id],
                'name' => ['label' => 'Church (City, State)', 'value' => fn (Church $church) => $church->display_name],
                'church_name' => ['label' => 'Church Name', 'value' => fn (Church $church) => $church->name],
                'short_name' => ['label' => 'Short Church Name', 'value' => fn (Church $church) => $church->shortened_name],
                'pastor' => ['label' => 'Pastor', 'value' => fn (Church $church) => $church->seniorPastor?->full_name ?: ($church->pastor ?: '')],
            ],
            'Contact' => [
                'email' => ['label' => 'Email', 'value' => fn (Church $church) => $church->email],
                'phone' => ['label' => 'Church Phone', 'value' => fn (Church $church) => $church->formatted_phone],
                'website' => ['label' => 'Website', 'value' => fn (Church $church) => $church->website],
            ],
            'Address' => [
                'location' => ['label' => 'Location', 'value' => fn (Church $church) => collect([$church->address_city, $church->address_state])->filter()->join(', ')],
                'address' => ['label' => 'Address', 'value' => fn (Church $church) => $this->csvAddress($church->address_street, $church->address_city, $church->address_state, $church->address_zip)],
                'address_street' => ['label' => 'Street', 'value' => fn (Church $church) => $church->address_street],
                'address_city' => ['label' => 'City', 'value' => fn (Church $church) => $church->address_city],
                'address_state' => ['label' => 'State', 'value' => fn (Church $church) => $church->address_state],
                'address_zip' => ['label' => 'Zip', 'value' => fn (Church $church) => $church->address_zip],
            ],
            'Status and Source' => [
                'christian_school' => ['label' => 'Christian School', 'value' => fn (Church $church) => $this->csvYesNo($church->has_christian_school)],
                'home_people_count' => ['label' => 'People', 'value' => fn (Church $church) => $church->home_people_count],
                'pipedrive_id' => ['label' => 'Pipedrive ID', 'value' => fn (Church $church) => $this->externalSourceId($church, 'pipedrive')],
                'pipedrive_last_synced_at' => ['label' => 'Pipedrive Last Synced', 'value' => fn (Church $church) => $this->externalSourceLastSynced($church, 'pipedrive')],
                'created_at' => ['label' => 'Created', 'value' => fn (Church $church) => $this->csvDate($church->created_at)],
                'updated_at' => ['label' => 'Updated', 'value' => fn (Church $church) => $this->csvDate($church->updated_at)],
            ],
        ];
    }

    protected function churchSortableColumns(): array
    {
        return [
            'name' => 'name',
            'pastor' => fn (Builder $query, string $direction) => $query
                ->leftJoin('people as sort_senior_pastors', 'sort_senior_pastors.id', '=', 'churches.senior_pastor_id')
                ->select('churches.*')
                ->orderBy('sort_senior_pastors.last_name', $direction)
                ->orderBy('sort_senior_pastors.first_name', $direction),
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

    public function create(Request $request): View
    {
        try {
            $integrationContext = $this->integrationContext($request);
        } catch (ValidationException $exception) {
            abort(422, $exception->validator->errors()->first());
        }

        return view('churches.create', $this->createData($integrationContext));
    }

    public function drawerCreate(): View
    {
        return view('churches._drawer-create', $this->createData());
    }

    protected function createData(array $integrationContext = []): array
    {
        return [
            'church' => new Church([
                'name' => $integrationContext['name'] ?? null,
            ]),
            'integrationSource' => $integrationContext['source'] ?? null,
            'integrationState' => $integrationContext['state'] ?? null,
        ];
    }

    public function store(Request $request): RedirectResponse|Response
    {
        $integrationContext = $this->integrationContext($request);
        $maverickCallbackUrl = ($integrationContext['source'] ?? null) === 'maverick'
            ? $this->maverickChurchCreatedCallbackUrl()
            : null;

        try {
            $validated = $this->validatedData($request);
            $seniorPastor = $this->selectedSeniorPastor($request, $validated);
            $church = ($integrationContext['source'] ?? null) === 'maverick'
                ? $this->persistMaverickChurch($validated, $integrationContext, $seniorPastor)
                : $this->persistChurch($validated, null, $seniorPastor);
        } catch (\Throwable $exception) {
            $originalException = $exception;
            $exception = $this->asValidationException($exception);

            if (! $exception) {
                throw $originalException;
            }

            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('churches._drawer-create', array_merge($this->createData(), [
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ])), 422);
            }

            if (($integrationContext['source'] ?? null) === 'maverick') {
                $exception->redirectTo(route('churches.create', $integrationContext));
            }

            throw $exception;
        }

        if ($this->isHtmx($request)) {
            $church = $this->loadChurchForDrawer($church->fresh());

            return response()->view('churches._drawer', [
                'church' => $church,
                'timelineItems' => app(ChurchTimeline::class)->itemsFor($church, $request->user())->take(6),
            ]);
        }

        if ($maverickCallbackUrl) {
            return redirect()->away($maverickCallbackUrl.'?'.http_build_query([
                'church_id' => $church->public_uuid,
                'state' => $integrationContext['state'],
            ], '', '&', PHP_QUERY_RFC3986));
        }

        return redirect()->route('churches.show', $church)
            ->with('status', 'Church created successfully.');
    }

    public function show(Request $request, Church $church): View
    {
        $visiblePeople = $church->homePeople()
            ->visibleToUser($request->user())
            ->with('personRoles')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
        $church->load('seniorPastor:id,first_name,last_name,email,phone,mobile_phone,home_phone,preferred_phone_type');
        if ($church->seniorPastor && ! $request->user()->canViewPerson($church->seniorPastor)) {
            $church->setRelation('seniorPastor', null);
        }
        $church->setRelation('homePeople', $visiblePeople);

        return view('churches.show', [
            'church' => $church,
            'timelineItems' => app(ChurchTimeline::class)->itemsFor($church, $request->user()),
        ]);
    }

    public function showByPublicUuid(string $publicUuid): RedirectResponse
    {
        $church = Church::query()->where('public_uuid', $publicUuid)->firstOrFail();

        return redirect()->route('churches.show', $church);
    }

    public function drawer(Request $request, Church $church): View
    {
        return view('churches._drawer', [
            'church' => $this->loadChurchForDrawer($church, $request),
            'timelineItems' => app(ChurchTimeline::class)->itemsFor($church, $request->user())->take(6),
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
            $validated = $this->validatedData($request);
            $seniorPastor = $this->selectedSeniorPastor($request, $validated);
            $this->validateSeniorPastorTransition($request, $church, $seniorPastor);
            $church = $this->persistChurch($validated, $church, $seniorPastor);
        } catch (\Throwable $exception) {
            $originalException = $exception;
            $exception = $this->asValidationException($exception);

            if (! $exception) {
                throw $originalException;
            }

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
            $church = $this->loadChurchForDrawer($church->fresh(), $request);

            return response()->view('churches._drawer', [
                'church' => $church,
                'timelineItems' => app(ChurchTimeline::class)->itemsFor($church, $request->user())->take(6),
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
        $website = trim((string) $request->input('website', ''));

        if ($website === '') {
            $request->merge(['website' => null]);
        } elseif (! preg_match('/^https?:\/\//i', $website)) {
            $request->merge(['website' => 'https://'.$website]);
        } else {
            $request->merge(['website' => $website]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'senior_pastor_id' => ['nullable', 'integer', 'exists:people,id'],
            'senior_pastor_transition_confirmed' => ['nullable', 'boolean'],
            'senior_pastor_ministry_role' => ['nullable', Rule::in(array_keys(Person::MINISTRY_ROLE_OPTIONS))],
            'previous_senior_pastor_ministry_role' => ['nullable', Rule::in(array_keys(Person::MINISTRY_ROLE_OPTIONS))],
            'previous_senior_pastor_changes_church' => ['nullable', 'boolean'],
            'previous_senior_pastor_home_church_id' => ['nullable', 'integer', 'exists:churches,id'],
            'senior_pastor_started_unknown' => ['nullable', 'boolean'],
            'senior_pastor_started_year' => ['nullable', 'integer', 'between:1800,2200'],
            'senior_pastor_started_month' => ['nullable', 'integer', 'between:1,12'],
            'senior_pastor_started_day' => ['nullable', 'integer', 'between:1,31'],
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

    protected function integrationContext(Request $request): array
    {
        $request->validate([
            'source' => ['nullable', Rule::in(['maverick'])],
        ]);

        if ($request->input('source') !== 'maverick') {
            return [];
        }

        return $request->validate([
            'source' => ['required', Rule::in(['maverick'])],
            'state' => ['required', 'string', 'max:2048'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);
    }

    protected function maverickChurchCreatedCallbackUrl(): string
    {
        $url = (string) config('integrations.maverick_church_creation.callback_url');
        $scheme = parse_url($url, PHP_URL_SCHEME);

        if (! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array($scheme, ['http', 'https'], true)
            || ($scheme !== 'https' && ! app()->environment(['local', 'testing']))
            || parse_url($url, PHP_URL_QUERY) !== null
            || parse_url($url, PHP_URL_FRAGMENT) !== null) {
            throw new \LogicException('MAVERICK_CHURCH_CREATED_CALLBACK_URL must be an absolute HTTPS URL without a query string or fragment (HTTP is allowed only in local and testing environments).');
        }

        return $url;
    }

    protected function guardAgainstDuplicateMaverickChurch(array $validated, array $integrationContext): void
    {
        if (($integrationContext['source'] ?? null) !== 'maverick') {
            return;
        }

        $name = $this->normalizedChurchPart($validated['name'] ?? null);
        $city = $this->normalizedChurchPart($validated['address_city'] ?? null);
        $state = strtoupper(trim((string) ($validated['address_state'] ?? '')));

        if ($name === '' || $city === '' || $state === '') {
            return;
        }

        $matchingChurchExists = Church::query()
            ->whereRaw('LOWER(address_state) = ?', [strtolower($state)])
            ->get(['id', 'name', 'address_city'])
            ->contains(fn (Church $church) => $this->normalizedChurchPart($church->name) === $name
                && $this->normalizedChurchPart($church->address_city) === $city);

        if ($matchingChurchExists) {
            throw ValidationException::withMessages([
                'name' => 'A church with this name, city, and state already exists. Search for and select the existing church instead.',
            ]);
        }
    }

    protected function persistMaverickChurch(array $validated, array $integrationContext, ?Person $seniorPastor): Church
    {
        $parts = $this->maverickChurchIdentityParts($validated);

        if (in_array('', $parts, true)) {
            return $this->persistChurch($validated, null, $seniorPastor);
        }

        $lockName = 'maverick-church-create:'.hash('sha256', implode('|', $parts));

        return Cache::lock($lockName, 30)->block(10, function () use ($validated, $integrationContext, $seniorPastor): Church {
            $this->guardAgainstDuplicateMaverickChurch($validated, $integrationContext);

            return $this->persistChurch($validated, null, $seniorPastor);
        });
    }

    protected function maverickChurchIdentityParts(array $validated): array
    {
        return [
            $this->normalizedChurchPart($validated['name'] ?? null),
            $this->normalizedChurchPart($validated['address_city'] ?? null),
            strtoupper(trim((string) ($validated['address_state'] ?? ''))),
        ];
    }

    protected function normalizedChurchPart(?string $value): string
    {
        return Str::of((string) $value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->toString();
    }

    protected function selectedSeniorPastor(Request $request, array $validated): ?Person
    {
        if (! array_key_exists('senior_pastor_id', $validated) || blank($validated['senior_pastor_id'])) {
            return null;
        }

        $person = Person::query()
            ->visibleToUser($request->user())
            ->find((int) $validated['senior_pastor_id']);

        if (! $person) {
            throw ValidationException::withMessages([
                'senior_pastor_id' => 'The selected person is not available to your account.',
            ]);
        }

        return $person;
    }

    protected function persistChurch(array $validated, ?Church $church, ?Person $seniorPastor): Church
    {
        return DB::transaction(function () use ($validated, $church, $seniorPastor): Church {
            $attributes = Arr::except($validated, $this->seniorPastorAttributeKeys());
            $isExistingChurch = (bool) $church;
            $previousSeniorPastorId = $church?->senior_pastor_id;

            if ($church) {
                $church = Church::query()->lockForUpdate()->findOrFail($church->id);
                $church->fill($attributes)->save();
            } else {
                $church = Church::create($attributes);
            }

            if (array_key_exists('senior_pastor_id', $validated)) {
                if ($isExistingChurch && $seniorPastor && (int) $previousSeniorPastorId !== (int) $seniorPastor->id) {
                    $church = app(SeniorPastorAssignmentService::class)->transition(
                        $church,
                        $seniorPastor,
                        $validated['senior_pastor_ministry_role'],
                        $validated['previous_senior_pastor_ministry_role'] ?? null,
                        ($validated['previous_senior_pastor_changes_church'] ?? false)
                            ? (int) $validated['previous_senior_pastor_home_church_id']
                            : null,
                        $this->seniorPastorTransitionDates($validated),
                    );
                } else {
                    app(SeniorPastorAssignmentService::class)->assign($church, $seniorPastor);
                }
            }

            return $church->refresh();
        });
    }

    protected function validateSeniorPastorTransition(Request $request, Church $church, ?Person $seniorPastor): void
    {
        if (! $this->requiresSeniorPastorTransition($church, $seniorPastor)) {
            return;
        }

        $request->validate([
            'senior_pastor_transition_confirmed' => ['accepted'],
            'senior_pastor_ministry_role' => ['required', Rule::in(array_keys(Person::MINISTRY_ROLE_OPTIONS))],
            'previous_senior_pastor_ministry_role' => [Rule::requiredIf((bool) $church->senior_pastor_id), 'nullable', Rule::in(array_keys(Person::MINISTRY_ROLE_OPTIONS))],
            'previous_senior_pastor_changes_church' => ['nullable', 'boolean'],
            'previous_senior_pastor_home_church_id' => [
                Rule::requiredIf($request->boolean('previous_senior_pastor_changes_church')),
                'nullable',
                'integer',
                'exists:churches,id',
                Rule::notIn([$church->id]),
            ],
            'senior_pastor_started_unknown' => ['nullable', 'boolean'],
            'senior_pastor_started_year' => [Rule::requiredIf(! $request->boolean('senior_pastor_started_unknown')), 'nullable', 'integer', 'between:1800,2200'],
            'senior_pastor_started_month' => ['nullable', 'integer', 'between:1,12'],
            'senior_pastor_started_day' => ['nullable', 'integer', 'between:1,31'],
        ], [
            'senior_pastor_transition_confirmed.accepted' => 'Confirm the senior pastor transition before saving.',
            'senior_pastor_started_year.required' => 'Enter at least the year this person became senior pastor.',
        ]);
    }

    protected function requiresSeniorPastorTransition(Church $church, ?Person $seniorPastor): bool
    {
        return $seniorPastor && (int) ($church->senior_pastor_id ?? 0) !== (int) $seniorPastor->id;
    }

    protected function seniorPastorTransitionDates(array $validated): array
    {
        $dateUnknown = (bool) ($validated['senior_pastor_started_unknown'] ?? false);
        $dateParts = $dateUnknown ? [] : [
            'year' => $validated['senior_pastor_started_year'] ?? null,
            'month' => $validated['senior_pastor_started_month'] ?? null,
            'day' => $validated['senior_pastor_started_day'] ?? null,
        ];

        return [
            'started_at' => $dateParts,
            'previous_ended_at' => $dateParts,
            'previous_ended_unknown' => $dateUnknown,
        ];
    }

    protected function seniorPastorAttributeKeys(): array
    {
        return [
            'senior_pastor_id',
            'senior_pastor_transition_confirmed',
            'senior_pastor_ministry_role',
            'previous_senior_pastor_ministry_role',
            'previous_senior_pastor_changes_church',
            'previous_senior_pastor_home_church_id',
            'senior_pastor_started_unknown',
            'senior_pastor_started_year',
            'senior_pastor_started_month',
            'senior_pastor_started_day',
        ];
    }

    protected function asValidationException(\Throwable $exception): ?ValidationException
    {
        if ($exception instanceof ValidationException) {
            return $exception;
        }

        if ($exception instanceof SeniorPastorAssignmentException) {
            return ValidationException::withMessages([
                'senior_pastor_id' => $exception->getMessage(),
            ]);
        }

        return null;
    }

    protected function loadChurchForDrawer(Church $church, ?Request $request = null): Church
    {
        $church->load('seniorPastor:id,first_name,last_name,email,phone,mobile_phone,home_phone,preferred_phone_type');
        $user = $request?->user() ?? auth()->user();
        if ($church->seniorPastor && $user && ! $user->canViewPerson($church->seniorPastor)) {
            $church->setRelation('seniorPastor', null);
        }
        $church->loadCount(['homePeople' => fn (Builder $query) => $user ? $query->visibleToUser($user) : $query->whereRaw('1 = 0')]);

        $church->setRelation('homePeople', $church->homePeople()
            ->when($user, fn (Builder $query) => $query->visibleToUser($user))
            ->when(! $user, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->with('personRoles')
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
                $query->search($filters['search']);
            })
            ->when($filters['state'] !== '', fn (Builder $query) => $query->where('address_state', $filters['state']))
            ->when($filters['city'] !== '', fn (Builder $query) => $query->where('address_city', $filters['city']))
            ->when($filters['has_christian_school'] !== '', fn (Builder $query) => $query->where('has_christian_school', $filters['has_christian_school'] === 'yes'))
            ->when($filters['has_pastor'] !== '', function (Builder $query) use ($filters) {
                $filters['has_pastor'] === 'yes'
                    ? $query->whereNotNull('senior_pastor_id')
                    : $query->whereNull('senior_pastor_id');
            })
            ->when($filters['has_people'] !== '', function (Builder $query) use ($filters) {
                $filters['has_people'] === 'yes'
                    ? $query->has('homePeople')
                    : $query->doesntHave('homePeople');
            });
    }
}
