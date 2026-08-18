<?php

namespace App\Http\Controllers;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\Church;
use App\Models\Person;
use App\Models\RecruitingProfile;
use App\Models\SegmentScope;
use App\Models\Tag;
use App\Models\User;
use App\Services\PersonHistoryRecorder;
use App\Services\SeniorPastorAssignmentService;
use App\Support\PersonPhone;
use App\Support\PersonTimeline;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecruitIntakeController extends Controller
{
    protected const US_STATES = [
        'AL' => 'Alabama',
        'AK' => 'Alaska',
        'AZ' => 'Arizona',
        'AR' => 'Arkansas',
        'CA' => 'California',
        'CO' => 'Colorado',
        'CT' => 'Connecticut',
        'DE' => 'Delaware',
        'FL' => 'Florida',
        'GA' => 'Georgia',
        'HI' => 'Hawaii',
        'ID' => 'Idaho',
        'IL' => 'Illinois',
        'IN' => 'Indiana',
        'IA' => 'Iowa',
        'KS' => 'Kansas',
        'KY' => 'Kentucky',
        'LA' => 'Louisiana',
        'ME' => 'Maine',
        'MD' => 'Maryland',
        'MA' => 'Massachusetts',
        'MI' => 'Michigan',
        'MN' => 'Minnesota',
        'MS' => 'Mississippi',
        'MO' => 'Missouri',
        'MT' => 'Montana',
        'NE' => 'Nebraska',
        'NV' => 'Nevada',
        'NH' => 'New Hampshire',
        'NJ' => 'New Jersey',
        'NM' => 'New Mexico',
        'NY' => 'New York',
        'NC' => 'North Carolina',
        'ND' => 'North Dakota',
        'OH' => 'Ohio',
        'OK' => 'Oklahoma',
        'OR' => 'Oregon',
        'PA' => 'Pennsylvania',
        'RI' => 'Rhode Island',
        'SC' => 'South Carolina',
        'SD' => 'South Dakota',
        'TN' => 'Tennessee',
        'TX' => 'Texas',
        'UT' => 'Utah',
        'VT' => 'Vermont',
        'VA' => 'Virginia',
        'WA' => 'Washington',
        'WV' => 'West Virginia',
        'WI' => 'Wisconsin',
        'WY' => 'Wyoming',
    ];

    protected const VISIT_INTEREST_TAG = [
        'name' => 'Interested in visiting campus',
        'slug' => 'recruiting-interested-in-visiting-campus',
    ];

    protected const APPLICATION_INTEREST_TAG = [
        'name' => 'Interested in applying to Providence',
        'slug' => 'recruiting-interested-in-applying-to-providence',
    ];

    public function create(Request $request): View
    {
        return view('recruiting.intake.create', $this->createData($request));
    }

    public function drawerCreate(Request $request): View
    {
        return view('recruiting.intake._drawer-create', $this->createData($request, drawer: true));
    }

    public function duplicateCandidates(Request $request): View
    {
        $payload = $this->duplicatePayload($request);
        $searched = $this->hasDuplicateSearchSignal($payload);

        return view('recruiting.intake._duplicate-candidates', [
            'candidates' => $searched ? $this->duplicateCandidatesFor($payload, $request) : collect(),
            'searched' => $searched,
            'selectedPersonId' => $request->integer('existing_person_id') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse|Response
    {
        try {
            $attributes = $this->validatedData($request);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('recruiting.intake._drawer-create', array_merge($this->createData($request, drawer: true), [
                    'errors' => $exception->validator->errors(),
                ])), 422);
            }

            throw $exception;
        }

        try {
            [$person, $selectedChurch] = DB::transaction(function () use ($attributes, $request): array {
                $church = $this->resolveChurch($attributes);

                if ($church && filled($attributes['church_senior_pastor_id'] ?? null)) {
                    $seniorPastor = Person::query()
                        ->visibleToUser($request->user())
                        ->findOrFail((int) $attributes['church_senior_pastor_id']);
                    $assignments = app(SeniorPastorAssignmentService::class);

                    if ($church->wasRecentlyCreated && ! $seniorPastor->home_church_id) {
                        $assignments->transferHomeChurch(
                            $seniorPastor,
                            $church->id,
                            fn (Person $person) => $assignments->assign($church, $person, source: 'recruit_intake'),
                        );
                    } else {
                        $assignments->assign($church, $seniorPastor, source: 'recruit_intake');
                    }

                    $church->refresh();
                }

                $person = $this->resolvePerson($attributes, $church, $request);
                $profile = $this->syncRecruitingProfile($person, $attributes, $church);

                $this->attachInterestTags($profile, $attributes);
                $this->recordIntakeNote($person, $attributes, $request);

                $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
                $person->syncRoles($person->derivedRoles());

                app(PersonHistoryRecorder::class)->record(
                    $person,
                    'recruit_intake_submitted',
                    $person->full_name.' was submitted through recruit intake.',
                    subject: $profile,
                    user: $request->user(),
                    source: 'recruit_intake',
                    metadata: [
                        'used_existing_person' => filled($attributes['existing_person_id'] ?? null),
                        'origin' => $attributes['origin'] ?? null,
                    ],
                );

                return [$person, $church];
            });
        } catch (SeniorPastorAssignmentException $exception) {
            throw ValidationException::withMessages([
                'church_senior_pastor_id' => $exception->getMessage(),
            ]);
        }

        if ($this->isHtmx($request)) {
            return response()->view('people._drawer', $this->personDrawerData($person->fresh(), 'recruiting'));
        }

        if (($attributes['after_submit'] ?? null) === 'another') {
            $redirect = redirect()->route('recruiting.intake.create')
                ->with('status', $person->full_name.' was saved. Add the next recruit.');

            if ($selectedChurch) {
                $redirect
                    ->withInput(['home_church_id' => $selectedChurch->id])
                    ->with('recruit_intake_continue', true);
            }

            return $redirect;
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Recruit saved.');
    }

    protected function createData(Request $request, bool $drawer = false): array
    {
        return [
            'drawer' => $drawer,
            'genders' => Person::GENDERS,
            'interestLevels' => Person::INTEREST_LEVELS,
            'origins' => Person::ORIGINS,
            'majors' => Person::MAJORS_OF_INTEREST,
            'recruiterOptions' => $this->recruiterOptions(),
            'defaultRecruiterId' => $this->defaultRecruiterId($request),
            'defaultInterestLevel' => Person::DEFAULT_INTEREST_LEVEL,
            'stateOptions' => self::US_STATES,
        ];
    }

    protected function validatedData(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'existing_person_id' => ['nullable', 'integer', Rule::exists('people', 'id')],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', Rule::in(Person::GENDERS)],
            'birthday' => ['nullable', 'date'],
            'hs_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
            'email' => ['nullable', 'email', 'max:255'],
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
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            'address_state' => ['nullable', 'string', 'size:2'],
            'address_zip' => ['nullable', 'string', 'max:20'],
            'home_church_id' => ['nullable', 'integer', Rule::exists('churches', 'id')],
            'church_name' => ['nullable', 'string', 'max:255'],
            'church_pastor' => ['nullable', 'string', 'max:255'],
            'church_senior_pastor_id' => ['nullable', 'integer', Rule::exists('people', 'id')],
            'church_address_street' => ['nullable', 'string', 'max:255'],
            'church_address_city' => ['nullable', 'string', 'max:255'],
            'church_address_state' => ['nullable', 'string', 'size:2', Rule::in(array_keys(self::US_STATES))],
            'church_address_zip' => ['nullable', 'string', 'max:20'],
            'interest_level' => ['nullable', Rule::in(Person::INTEREST_LEVELS)],
            'origin' => ['nullable', Rule::in(Person::ORIGINS)],
            'recruiter_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (filled($value) && ! $this->activeRecruiterExists($value)) {
                        $fail('The selected recruiter must be an active Recruiting user.');
                    }
                },
            ],
            'majors_of_interest' => ['nullable', 'array'],
            'majors_of_interest.*' => ['required', Rule::in(Person::MAJORS_OF_INTEREST)],
            'visit_interest' => ['nullable', 'boolean'],
            'application_interest' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'after_submit' => ['nullable', Rule::in(['show', 'another'])],
        ]);

        $validator->after(function ($validator) use ($request): void {
            if (filled($request->input('home_church_id')) || ! $this->newChurchRequested($request)) {
                return;
            }

            foreach (['church_name', 'church_address_city', 'church_address_state'] as $field) {
                if (blank($request->input($field))) {
                    $validator->errors()->add($field, 'The '.str_replace('_', ' ', $field).' field is required when adding a new church.');
                }
            }

            $name = trim((string) $request->input('church_name'));
            $city = trim((string) $request->input('church_address_city'));
            $state = strtoupper(trim((string) $request->input('church_address_state')));

            if (filled($name) && filled($city) && filled($state) && $this->matchingChurchExists($name, $city, $state)) {
                $validator->errors()->add('church_name', 'A church with this name, city, and state already exists. Search for and select the existing church.');
            }
        });

        $validated = $validator->validate();
        $validated['phone'] = PhoneNumber::normalize($validated['phone'] ?? null, (bool) ($validated['phone_international'] ?? false));
        $validated['interest_level'] = $validated['interest_level'] ?? Person::DEFAULT_INTEREST_LEVEL;
        $validated['majors_of_interest'] = collect($validated['majors_of_interest'] ?? [])->filter()->unique()->values()->all();

        foreach (['address_state', 'church_address_state'] as $stateField) {
            if (filled($validated[$stateField] ?? null)) {
                $validated[$stateField] = strtoupper($validated[$stateField]);
            }
        }

        foreach (['visit_interest', 'application_interest'] as $booleanField) {
            $validated[$booleanField] = (bool) ($validated[$booleanField] ?? false);
        }

        unset($validated['phone_international']);

        return $validated;
    }

    protected function newChurchRequested(Request $request): bool
    {
        return collect([
            'church_name',
            'church_pastor',
            'church_senior_pastor_id',
            'church_address_street',
            'church_address_city',
            'church_address_state',
            'church_address_zip',
        ])->contains(fn (string $field) => filled($request->input($field)));
    }

    protected function matchingChurchExists(string $name, string $city, string $state): bool
    {
        $name = $this->normalizedChurchPart($name);
        $city = $this->normalizedChurchPart($city);
        $state = strtoupper(trim($state));

        if ($name === '' || $city === '' || $state === '') {
            return false;
        }

        return Church::query()
            ->where('address_state', $state)
            ->get(['id', 'name', 'address_city', 'address_state'])
            ->contains(fn (Church $church) => $this->normalizedChurchPart($church->name) === $name
                && $this->normalizedChurchPart($church->address_city) === $city);
    }

    protected function normalizedChurchPart(?string $value): string
    {
        return Str::of((string) $value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->toString();
    }

    protected function resolveChurch(array $attributes): ?Church
    {
        if (filled($attributes['home_church_id'] ?? null)) {
            return Church::query()->find((int) $attributes['home_church_id']);
        }

        if (blank($attributes['church_name'] ?? null)) {
            return null;
        }

        return Church::create([
            'name' => trim((string) $attributes['church_name']),
            'pastor' => $attributes['church_pastor'] ?? null,
            'address_street' => $attributes['church_address_street'] ?? null,
            'address_city' => $attributes['church_address_city'] ?? null,
            'address_state' => $attributes['church_address_state'] ?? null,
            'address_zip' => $attributes['church_address_zip'] ?? null,
        ]);
    }

    protected function resolvePerson(array $attributes, ?Church $church, Request $request): Person
    {
        $personAttributes = $this->personAttributes($attributes, $church, $request);
        $existingPersonId = filled($attributes['existing_person_id'] ?? null) ? (int) $attributes['existing_person_id'] : null;

        if (! $existingPersonId) {
            $person = Person::create($personAttributes);
            $person->syncFoundationFromLegacy();

            return $person;
        }

        $person = Person::query()->visibleToUser($request->user())->findOrFail($existingPersonId);
        if ((int) ($person->home_church_id ?? 0) !== (int) ($personAttributes['home_church_id'] ?? 0)) {
            app(SeniorPastorAssignmentService::class)->clearForPerson($person);
        }
        $person->fill($this->filledPersonAttributes($personAttributes));

        if ($person->isDirty()) {
            $person->save();
            $person->syncFoundationFromLegacy();
        }

        return $person;
    }

    protected function personAttributes(array $attributes, ?Church $church, Request $request): array
    {
        return [
            'first_name' => $attributes['first_name'],
            'last_name' => $attributes['last_name'],
            'email' => $attributes['email'] ?? null,
            'phone' => $attributes['phone'] ?? null,
            'home_church_id' => $church?->id,
            'gender' => $attributes['gender'] ?? null,
            'birthday' => $attributes['birthday'] ?? null,
            'address_street' => $attributes['address_street'] ?? null,
            'address_city' => $attributes['address_city'] ?? null,
            'address_state' => $attributes['address_state'] ?? null,
            'address_zip' => $attributes['address_zip'] ?? null,
            'submitted_by' => $request->user()?->name,
        ];
    }

    protected function filledPersonAttributes(array $attributes): array
    {
        return collect($attributes)
            ->filter(fn (mixed $value) => filled($value))
            ->all();
    }

    protected function syncRecruitingProfile(Person $person, array $attributes, ?Church $church): RecruitingProfile
    {
        return $person->recruitingProfile()->updateOrCreate([], [
            'engagement_stage' => Person::stageFromInterestLevel($attributes['interest_level']) ?? Person::DEFAULT_RECRUITING_ENGAGEMENT_STAGE,
            'hs_grad_year' => $attributes['hs_grad_year'] ?? null,
            'majors_of_interest' => $attributes['majors_of_interest'] ?: null,
            'origin' => $attributes['origin'] ?? null,
            'recruited_church_id' => $church?->id,
            'recruiter_id' => filled($attributes['recruiter_id'] ?? null) ? (int) $attributes['recruiter_id'] : null,
            'inactive_at' => null,
            'inactive_reason' => null,
        ]);
    }

    protected function attachInterestTags(RecruitingProfile $profile, array $attributes): void
    {
        $tagIds = collect([
            ($attributes['visit_interest'] ?? false) ? $this->recruitingInterestTag(self::VISIT_INTEREST_TAG)->id : null,
            ($attributes['application_interest'] ?? false) ? $this->recruitingInterestTag(self::APPLICATION_INTEREST_TAG)->id : null,
        ])->filter()->values();

        if ($tagIds->isEmpty()) {
            return;
        }

        $profile->tags()->syncWithoutDetaching(
            $tagIds->mapWithKeys(fn (int $id) => [$id => ['source' => 'recruit_intake']])->all()
        );
    }

    protected function recruitingInterestTag(array $definition): Tag
    {
        $tag = Tag::query()->where('slug', $definition['slug'])->first();

        if ($tag) {
            if ($tag->normalizedScope() !== Tag::SCOPE_RECRUITING) {
                $tag->type = Tag::SCOPE_RECRUITING;
                $tag->save();
            }

            return $tag;
        }

        return Tag::create([
            'name' => $definition['name'],
            'slug' => $definition['slug'],
            'type' => Tag::SCOPE_RECRUITING,
            'status' => Tag::STATUS_ACTIVE,
        ]);
    }

    protected function recordIntakeNote(Person $person, array $attributes, Request $request): void
    {
        if (blank($attributes['notes'] ?? null)) {
            return;
        }

        $person->notes()->create([
            'body' => trim((string) $attributes['notes']),
            'format' => 'plain',
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);
    }

    protected function duplicatePayload(Request $request): array
    {
        return [
            'first_name' => trim((string) $request->input('first_name')),
            'last_name' => trim((string) $request->input('last_name')),
            'birthday' => filled($request->input('birthday')) ? (string) $request->input('birthday') : null,
            'email' => trim((string) $request->input('email')),
            'phone' => PhoneNumber::normalize($request->input('phone'), $request->boolean('phone_international')),
            'home_church_id' => $request->integer('home_church_id') ?: null,
            'hs_grad_year' => $request->integer('hs_grad_year') ?: null,
            'address_street' => trim((string) $request->input('address_street')),
            'address_city' => trim((string) $request->input('address_city')),
            'address_state' => strtoupper(trim((string) $request->input('address_state'))),
            'address_zip' => trim((string) $request->input('address_zip')),
            'existing_person_id' => $request->integer('existing_person_id') ?: null,
        ];
    }

    protected function hasDuplicateSearchSignal(array $payload): bool
    {
        return filled($payload['email'])
            || filled($payload['phone'])
            || (filled($payload['first_name']) && filled($payload['last_name']))
            || (filled($payload['last_name']) && filled($payload['home_church_id']))
            || $this->hasAddressSignal($payload);
    }

    protected function duplicateCandidatesFor(array $payload, Request $request): Collection
    {
        $candidates = Person::query()
            ->visibleToUser($request->user())
            ->select(['id', 'first_name', 'last_name', 'email', 'phone', 'mobile_phone', 'home_phone', 'preferred_phone_type', 'birthday', 'home_church_id', 'gender', 'address_street', 'address_city', 'address_state', 'address_zip', 'updated_at'])
            ->with([
                'homeChurch:id,name,senior_pastor_id,pastor,address_city,address_state',
                'homeChurch.seniorPastor:id,first_name,last_name',
                'recruitingProfile:id,person_id,engagement_stage,hs_grad_year,origin,majors_of_interest,recruited_church_id,recruiter_id,inactive_at',
                'recruitingProfile.tags:id,name,slug,type,status',
                'academicProfile:id,person_id,student_status,pbc_grad_year,completion_status',
                'ministryProfile:id,person_id,primary_role',
                'guestSpeakerProfile:id,person_id',
                'personRoles:id,person_id,role',
            ])
            ->when($payload['existing_person_id'], fn (Builder $query) => $query->whereKeyNot($payload['existing_person_id']))
            ->where(fn (Builder $query) => $this->applyDuplicateCandidateQuery($query, $payload))
            ->limit(30)
            ->get()
            ->map(fn (Person $person) => $this->scoreDuplicateCandidate($person, $payload))
            ->filter(fn (?array $candidate) => $candidate !== null)
            ->sortByDesc(fn (array $candidate) => sprintf('%03d-%s', $candidate['score'], $candidate['person']->updated_at?->timestamp ?? 0))
            ->take(8)
            ->values();

        return $candidates;
    }

    protected function applyDuplicateCandidateQuery(Builder $query, array $payload): void
    {
        $hasCondition = false;
        $or = function (callable $callback) use ($query, &$hasCondition): void {
            $hasCondition ? $query->orWhere($callback) : $query->where($callback);
            $hasCondition = true;
        };

        if (filled($payload['email'])) {
            $or(fn (Builder $query) => $query->where('email', $payload['email']));
        }

        if (filled($payload['phone'])) {
            $or(fn (Builder $query) => $query
                ->where('phone', 'like', '%'.$payload['phone'].'%')
                ->orWhere('mobile_phone', 'like', '%'.$payload['phone'].'%')
                ->orWhere('home_phone', 'like', '%'.$payload['phone'].'%'));
        }

        if (filled($payload['first_name']) || filled($payload['last_name'])) {
            $first = $payload['first_name'];
            $last = $payload['last_name'];

            $or(function (Builder $query) use ($first, $last): void {
                if (filled($first)) {
                    $query->where('first_name', 'like', '%'.$first.'%');
                }

                if (filled($last)) {
                    filled($first)
                        ? $query->orWhere('last_name', 'like', '%'.$last.'%')
                        : $query->where('last_name', 'like', '%'.$last.'%');
                }
            });
        }

        if (filled($payload['birthday'])) {
            $or(fn (Builder $query) => $query->whereDate('birthday', $payload['birthday']));
        }

        if (filled($payload['home_church_id'])) {
            $or(fn (Builder $query) => $query->where('home_church_id', $payload['home_church_id']));
        }

        if ($this->hasAddressSignal($payload)) {
            $or(function (Builder $query) use ($payload): void {
                if (filled($payload['address_street'])) {
                    $query->where('address_street', 'like', '%'.$payload['address_street'].'%');
                }

                if (filled($payload['address_zip'])) {
                    $query->orWhere('address_zip', $payload['address_zip']);
                }
            });
        }
    }

    protected function scoreDuplicateCandidate(Person $person, array $payload): ?array
    {
        $sameName = $this->sameFullName($person, $payload);
        $similarName = ! $sameName && $this->similarFullName($person, $payload);
        $sameBirthday = filled($payload['birthday']) && $person->birthday?->toDateString() === $payload['birthday'];
        $sameChurch = filled($payload['home_church_id']) && (int) $person->home_church_id === (int) $payload['home_church_id'];
        $sameGradYear = filled($payload['hs_grad_year']) && (int) $person->effectiveHsGradYear() === (int) $payload['hs_grad_year'];
        $sameEmail = filled($payload['email']) && Str::lower((string) $person->email) === Str::lower($payload['email']);
        $samePhone = filled($payload['phone']) && PersonPhone::has($person, $payload['phone']);
        $sameAddress = $this->sameAddress($person, $payload);
        $sameLastChurch = filled($payload['last_name']) && $this->normalizedNamePart($person->last_name) === $this->normalizedNamePart($payload['last_name']) && $sameChurch;

        $signals = collect();

        if ($sameName && $sameBirthday) {
            $signals->push($this->duplicateSignal('Strong', 'Same name and birthday', 70));
        }

        if ($similarName && $sameBirthday) {
            $signals->push($this->duplicateSignal('Strong', 'Similar name and same birthday', 65));
        }

        if ($sameName && $sameChurch && $sameGradYear) {
            $signals->push($this->duplicateSignal('Strong', 'Same full name, church, and HS grad year', 65));
        }

        if ($sameName && $sameChurch) {
            $signals->push($this->duplicateSignal('Strong', 'Same full name and church', 55));
        }

        if ($sameName && $sameGradYear) {
            $signals->push($this->duplicateSignal('Strong', 'Same full name and HS grad year', 50));
        }

        if ($sameName && $sameAddress) {
            $signals->push($this->duplicateSignal('Medium', 'Same full name and address', 45));
        }

        if ($sameName) {
            $signals->push($this->duplicateSignal('Medium', 'Exact first and last name', 35));
        }

        if ($similarName) {
            $signals->push($this->duplicateSignal('Weak', 'Similar name', 12));
        }

        if ($sameEmail) {
            $signals->push($this->duplicateSignal('Weak', $sameName || $similarName ? 'Same email' : 'Same email, different name', 10));
        }

        if ($samePhone) {
            $signals->push($this->duplicateSignal('Weak', $sameName || $similarName ? 'Same phone' : 'Same phone, different name', 10));
        }

        if ($sameLastChurch && ! $sameName) {
            $signals->push($this->duplicateSignal('Weak', 'Same last name and church', 15));
        }

        if ($sameAddress && ! $sameName) {
            $signals->push($this->duplicateSignal('Weak', 'Same address', 15));
        }

        if ($signals->isEmpty()) {
            return null;
        }

        $score = min(100, (int) $signals->sum('score'));

        return [
            'person' => $person,
            'score' => $score,
            'confidence' => $this->duplicateConfidence($score),
            'signals' => $signals->sortByDesc('score')->values(),
        ];
    }

    protected function duplicateSignal(string $strength, string $label, int $score): array
    {
        return compact('strength', 'label', 'score');
    }

    protected function duplicateConfidence(int $score): string
    {
        return match (true) {
            $score >= 60 => 'Strong',
            $score >= 35 => 'Medium',
            default => 'Related',
        };
    }

    protected function sameFullName(Person $person, array $payload): bool
    {
        return filled($payload['first_name'])
            && filled($payload['last_name'])
            && $this->normalizedNamePart($person->first_name) === $this->normalizedNamePart($payload['first_name'])
            && $this->normalizedNamePart($person->last_name) === $this->normalizedNamePart($payload['last_name']);
    }

    protected function similarFullName(Person $person, array $payload): bool
    {
        $first = $this->normalizedNamePart($payload['first_name']);
        $last = $this->normalizedNamePart($payload['last_name']);
        $personFirst = $this->normalizedNamePart($person->first_name);
        $personLast = $this->normalizedNamePart($person->last_name);

        if (blank($first) || blank($last) || blank($personFirst) || blank($personLast)) {
            return false;
        }

        return ($first === $personFirst && min(strlen($last), strlen($personLast)) >= 4 && levenshtein($last, $personLast) <= 2)
            || ($last === $personLast && min(strlen($first), strlen($personFirst)) >= 4 && levenshtein($first, $personFirst) <= 1);
    }

    protected function sameAddress(Person $person, array $payload): bool
    {
        if (! $this->hasAddressSignal($payload)) {
            return false;
        }

        $streetMatches = filled($payload['address_street'])
            && $this->normalizedAddressPart($person->address_street) === $this->normalizedAddressPart($payload['address_street']);
        $zipMatches = filled($payload['address_zip']) && trim((string) $person->address_zip) === $payload['address_zip'];
        $cityMatches = filled($payload['address_city'])
            && $this->normalizedAddressPart($person->address_city) === $this->normalizedAddressPart($payload['address_city']);
        $stateMatches = filled($payload['address_state']) && strtoupper((string) $person->address_state) === $payload['address_state'];

        return $streetMatches && ($zipMatches || ($cityMatches && $stateMatches));
    }

    protected function hasAddressSignal(array $payload): bool
    {
        return filled($payload['address_street']) && (filled($payload['address_zip']) || filled($payload['address_city']));
    }

    protected function normalizedNamePart(?string $value): string
    {
        return Str::of((string) $value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->toString();
    }

    protected function normalizedAddressPart(?string $value): string
    {
        return Str::of((string) $value)
            ->ascii()
            ->lower()
            ->replaceMatches('/\b(street|st|avenue|ave|road|rd|drive|dr|lane|ln|court|ct)\b/', '')
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->toString();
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

    protected function defaultRecruiterId(Request $request): ?int
    {
        return $request->user()?->canAccessSegment(SegmentScope::RECRUITING) ? $request->user()->id : null;
    }

    protected function personDrawerData(Person $person, ?string $drawerSnapshot = null): array
    {
        $person = $person
            ->load(['homeChurch', 'spouse', 'personRoles', 'recruitingProfile.recruiter', 'academicProfile', 'ministryProfile', 'guestSpeakerProfile', 'churchAffiliations.church', 'notes.creator', 'tags'])
            ->loadCount(['eventSpeakers as used_speaker_event_count' => fn (Builder $query) => $query->whereIn('status', ['confirmed', 'pending'])]);

        return [
            'person' => $person,
            'timelineItems' => app(PersonTimeline::class)->itemsFor($person),
            'drawerSnapshot' => $drawerSnapshot,
        ];
    }

    protected function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
