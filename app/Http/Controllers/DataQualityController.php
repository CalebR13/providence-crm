<?php

namespace App\Http\Controllers;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\Church;
use App\Models\ChurchDataQualityReview;
use App\Models\Person;
use App\Models\PersonDuplicateDecision;
use App\Models\PersonPhoneReview;
use App\Models\SegmentScope;
use App\Services\PersonDuplicateFinder;
use App\Services\PersonMergeService;
use App\Services\PersonPhoneReviewInventory;
use App\Services\SeniorPastorAssignmentService;
use App\Services\SeniorPastorMatcher;
use App\Support\PersonPhone;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DataQualityController extends Controller
{
    public function index(PersonDuplicateFinder $duplicates): View
    {
        $duplicateSummary = $duplicates->summary();
        $categories = $this->overviewCategories($duplicateSummary);

        return view('admin.data-quality.index', [
            'categories' => $categories,
            'tabs' => $this->dataQualityTabs('overview', $duplicateSummary, collect($categories)->sum('count')),
        ]);
    }

    public function duplicates(Request $request, PersonDuplicateFinder $duplicates): View
    {
        $groups = $duplicates->paginatedGroups(10, $request->integer('page') ?: null, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
        $groups->setCollection($groups->getCollection()->map(function (array $group) {
            $group['conflict_fields'] = $this->duplicateListConflictFields($group);

            return $group;
        }));
        $summary = $duplicates->summary();

        return view('admin.data-quality.duplicates.index', [
            'groups' => $groups,
            'summary' => $summary,
            'tabs' => $this->dataQualityTabs('duplicates', $summary),
        ]);
    }

    public function noChurch(): View
    {
        return $this->peopleListView('people-without-church', 'People with no church', $this->peopleWithoutChurchQuery(), 'no-church');
    }

    public function phoneReviews(Request $request): View
    {
        $status = in_array($request->query('status'), [PersonPhoneReview::STATUS_REVIEWED, PersonPhoneReview::STATUS_STALE], true)
            ? $request->query('status')
            : PersonPhoneReview::STATUS_PENDING;

        $reviews = PersonPhoneReview::query()
            ->where('status', $status)
            ->with(['person', 'selectedChurch', 'reviewedBy'])
            ->orderByDesc('has_exact_church_match')
            ->orderBy('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.data-quality.phone-reviews', [
            'reviews' => $reviews,
            'status' => $status,
            'tabs' => $this->dataQualityTabs('phones'),
            'counts' => PersonPhoneReview::query()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status'),
        ]);
    }

    public function refreshPhoneReviews(PersonPhoneReviewInventory $inventory): RedirectResponse
    {
        $summary = $inventory->sync(apply: true);

        return back()->with('status', "Phone review queue refreshed: {$summary['created']} created, {$summary['stale']} marked stale.");
    }

    public function reviewPhone(Request $request, PersonPhoneReview $phoneReview, PersonPhoneReviewInventory $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(PersonPhoneReview::DECISIONS)],
            'phone_type' => [Rule::requiredIf($request->input('decision') === 'shared'), 'nullable', Rule::in(['mobile', 'home'])],
            'selected_church_id' => [Rule::requiredIf(in_array($request->input('decision'), ['church_only', 'shared'], true)), 'nullable', 'integer', 'exists:churches,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $staleMessage = null;

        DB::transaction(function () use ($request, $phoneReview, $inventory, $validated, &$staleMessage): void {
            $review = PersonPhoneReview::query()->lockForUpdate()->findOrFail($phoneReview->id);

            if ($review->status !== PersonPhoneReview::STATUS_PENDING) {
                throw ValidationException::withMessages(['decision' => 'This phone review is no longer pending.']);
            }

            $person = Person::query()->lockForUpdate()->findOrFail($review->person_id);

            if ($person->phone !== $review->phone_snapshot) {
                $review->update(['status' => PersonPhoneReview::STATUS_STALE]);
                $staleMessage = 'The person phone changed after this review was created. Refresh the queue before deciding.';

                return;
            }

            if (! $person->isPhoneUnclassified()) {
                $review->update(['status' => PersonPhoneReview::STATUS_STALE]);
                $staleMessage = 'This person phone has already been classified. Refresh the queue before deciding.';

                return;
            }

            $decision = $validated['decision'];
            $church = null;

            if (in_array($decision, ['church_only', 'shared'], true)) {
                $churchId = (int) $validated['selected_church_id'];

                if (! in_array($churchId, $inventory->linkedChurchIds($person), true)) {
                    throw ValidationException::withMessages(['selected_church_id' => 'Select a church currently linked to this person.']);
                }

                $church = Church::query()->lockForUpdate()->findOrFail($churchId);
                $personPhone = PhoneNumber::normalizeForStorage($review->phone_snapshot);
                $churchPhone = PhoneNumber::normalizeForStorage($church->phone);

                if (filled($church->phone) && (! filled($churchPhone) || $churchPhone !== $personPhone)) {
                    throw ValidationException::withMessages(['selected_church_id' => 'The selected church already has a different phone number. No changes were made.']);
                }
            }

            if (in_array($decision, ['mobile', 'home', 'shared'], true)) {
                $phoneType = $decision === 'shared' ? $validated['phone_type'] : $decision;
                $person->forceFill([
                    $phoneType.'_phone' => $review->phone_snapshot,
                    'preferred_phone_type' => $phoneType,
                    'phone' => null,
                ])->save();
            } elseif ($decision === 'church_only') {
                if (blank($church->phone)) {
                    $church->update(['phone' => $review->phone_snapshot]);
                }

                $person->update(['phone' => null]);
            }

            if ($decision === 'shared' && blank($church->phone)) {
                $church->update(['phone' => $review->phone_snapshot]);
            }

            $review->update([
                'selected_church_id' => $church?->id,
                'status' => PersonPhoneReview::STATUS_REVIEWED,
                'decision' => $decision,
                'classified_phone_type' => in_array($decision, ['mobile', 'home', 'shared'], true) ? $phoneType : null,
                'notes' => $validated['notes'] ?? null,
                'reviewed_by' => $request->user()?->id,
                'reviewed_at' => now(),
            ]);
        });

        if ($staleMessage) {
            throw ValidationException::withMessages(['decision' => $staleMessage]);
        }

        return back()->with('status', 'Phone classification saved.');
    }

    public function compare(Request $request, string $groupKey, PersonDuplicateFinder $duplicates): View
    {
        $group = $duplicates->findGroup($groupKey);

        abort_unless($group, 404);

        $group['people']->each->loadMissing(['spouse', 'homeChurch']);
        $people = $group['people'];
        $requestedSurvivorId = $request->integer('survivor_id') ?: null;
        $requestedDuplicateId = $request->integer('duplicate_id') ?: null;
        $survivor = $people->firstWhere('id', $requestedSurvivorId) ?: $people->first();
        $duplicate = $people->firstWhere('id', $requestedDuplicateId) ?: $people->first(fn (Person $person) => $person->id !== $survivor->id);

        if ($duplicate && $duplicate->id === $survivor->id) {
            $duplicate = $people->first(fn (Person $person) => $person->id !== $survivor->id);
        }

        abort_unless($survivor && $duplicate, 404);

        return view('admin.data-quality.duplicates.compare', [
            'group' => $group,
            'people' => $people,
            'survivor' => $survivor,
            'duplicate' => $duplicate,
            'fieldComparisons' => $this->fieldComparisons($survivor, $duplicate),
            'relationSummaries' => $people->mapWithKeys(fn (Person $person) => [$person->id => $this->relationSummary($person)]),
            'tabs' => $this->dataQualityTabs('duplicates'),
        ]);
    }

    public function merge(Request $request, string $groupKey, PersonDuplicateFinder $duplicates, PersonMergeService $merger): RedirectResponse
    {
        $validated = $request->validate([
            'survivor_id' => ['required', 'integer', 'different:duplicate_id'],
            'duplicate_id' => ['required', 'integer'],
            'field_sources' => ['nullable', 'array'],
            'field_sources.*' => [Rule::in(['survivor', 'duplicate'])],
            'confirm_merge' => ['accepted'],
        ]);

        $group = $duplicates->findGroup($groupKey);

        abort_unless($group, 404);

        $groupIds = collect($group['person_ids']);

        if (! $groupIds->contains((int) $validated['survivor_id']) || ! $groupIds->contains((int) $validated['duplicate_id'])) {
            return back()->withErrors(['merge' => 'Both selected people must belong to this duplicate group.'])->withInput();
        }

        $survivor = Person::findOrFail((int) $validated['survivor_id']);
        $duplicate = Person::findOrFail((int) $validated['duplicate_id']);
        $this->authorizePersonMerge($request, $survivor);
        $this->authorizePersonMerge($request, $duplicate);
        $merger->merge($survivor, $duplicate, $validated['field_sources'] ?? [], $request->user());
        $status = $duplicate->full_name.' was merged into '.$survivor->full_name.'.';

        if ($request->boolean('merge_next')) {
            $nextGroup = app(PersonDuplicateFinder::class)->groups(withDetails: false)->first();

            if ($nextGroup) {
                return redirect()->route('admin.data-quality.duplicates.compare', $nextGroup['key'])
                    ->with('status', $status.' Next duplicate loaded.');
            }

            return redirect()->route('admin.data-quality.duplicates.index')
                ->with('status', $status.' No more duplicate groups are open.');
        }

        return redirect()->route('admin.data-quality.duplicates.index')
            ->with('status', $status);
    }

    protected function authorizePersonMerge(Request $request, Person $person): void
    {
        abort_unless($request->user()->canViewPerson($person), 403);
        abort_unless(collect(SegmentScope::keys())
            ->filter(fn (string $scope) => $person->hasSegmentScopeProfile($scope))
            ->every(fn (string $scope) => $request->user()->canEditSegment($scope)), 403);
    }

    public function dismiss(Request $request, string $groupKey, PersonDuplicateFinder $duplicates): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $group = $duplicates->findGroup($groupKey);

        abort_unless($group, 404);

        PersonDuplicateDecision::updateOrCreate([
            'group_key' => $group['key'],
        ], [
            'person_ids' => $group['person_ids'],
            'decision' => PersonDuplicateDecision::DECISION_DISMISSED,
            'notes' => $validated['notes'] ?? null,
            'decided_by' => $request->user()?->id,
            'decided_at' => now(),
        ]);

        return redirect()->route('admin.data-quality.duplicates.index')
            ->with('status', 'Duplicate group marked as not a duplicate.');
    }

    public function show(Request $request, string $category, SeniorPastorMatcher $matcher): View|RedirectResponse
    {
        return match ($category) {
            'people-without-roles' => $this->peopleListView($category, 'People with no roles assigned', $this->peopleWithoutRolesQuery()),
            'people-without-contact' => $this->peopleListView($category, 'People with no email and no phone', $this->peopleWithoutContactQuery()),
            'people-without-church' => redirect()->route('admin.data-quality.no-church'),
            'recruiting-without-hs-grad-year' => $this->peopleListView($category, 'People with recruiting status but no HS grad year', $this->recruitingWithoutHsGradYearQuery()),
            'possible-duplicates' => redirect()->route('admin.data-quality.duplicates.index'),
            'churches-without-pastor' => $this->churchesWithoutPastorView($request, $matcher),
            'churches-without-people' => $this->churchListView($category, 'Churches with no people', $this->churchesWithoutPeopleQuery()),
            default => abort(404),
        };
    }

    public function linkSeniorPastor(Request $request, Church $church, SeniorPastorMatcher $matcher, SeniorPastorAssignmentService $assignments): RedirectResponse
    {
        $validated = $request->validate([
            'person_id' => ['required', 'integer', 'exists:people,id'],
        ]);

        if ($church->senior_pastor_id) {
            return back()->withErrors(['person_id' => 'This church already has a linked senior pastor.']);
        }

        $person = Person::query()->findOrFail((int) $validated['person_id']);
        $isCandidate = $matcher->candidates($church)->contains(fn (Person $candidate): bool => $candidate->is($person));

        if (! $isCandidate) {
            return back()
                ->withErrors(['person_id' => 'Select a Pastor candidate whose home church matches this church.'])
                ->withInput();
        }

        try {
            $assignments->assign($church, $person, source: 'data_quality');
        } catch (SeniorPastorAssignmentException $exception) {
            return back()->withErrors(['person_id' => $exception->getMessage()])->withInput();
        }

        ChurchDataQualityReview::query()
            ->where('church_id', $church->id)
            ->where('issue_key', ChurchDataQualityReview::ISSUE_MISSING_SENIOR_PASTOR)
            ->delete();

        return back()->with('status', $person->full_name.' is now linked as the senior pastor.');
    }

    public function reviewMissingSeniorPastor(Request $request, Church $church): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in([
                ChurchDataQualityReview::DECISION_NO_CURRENT_PASTOR,
                ChurchDataQualityReview::DECISION_DEFERRED,
            ])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($church->senior_pastor_id) {
            return back()->withErrors(['decision' => 'This church already has a linked senior pastor.']);
        }

        ChurchDataQualityReview::updateOrCreate([
            'church_id' => $church->id,
            'issue_key' => ChurchDataQualityReview::ISSUE_MISSING_SENIOR_PASTOR,
        ], [
            'decision' => $validated['decision'],
            'notes' => $validated['notes'] ?? null,
            'decided_by' => $request->user()?->id,
            'decided_at' => now(),
        ]);

        return back()->with('status', 'Church review decision saved.');
    }

    public function reopenMissingSeniorPastorReview(Church $church): RedirectResponse
    {
        ChurchDataQualityReview::query()
            ->where('church_id', $church->id)
            ->where('issue_key', ChurchDataQualityReview::ISSUE_MISSING_SENIOR_PASTOR)
            ->delete();

        return back()->with('status', 'Church returned to the unresolved review queue.');
    }

    protected function peopleListView(string $category, string $title, Builder $query, ?string $activeTab = null): View
    {
        return view('admin.data-quality.people-list', [
            'title' => $title,
            'category' => $category,
            'tabs' => $this->dataQualityTabs($activeTab),
            'people' => $query->with(['homeChurch.seniorPastor', 'personRoles', 'recruitingProfile'])->orderBy('people.last_name')->orderBy('people.first_name')->paginate(50),
        ]);
    }

    protected function churchListView(string $category, string $title, Builder $query): View
    {
        return view('admin.data-quality.church-list', [
            'title' => $title,
            'category' => $category,
            'tabs' => $this->dataQualityTabs(),
            'churches' => $query
                ->with('seniorPastor:id,first_name,last_name')
                ->withCount('homePeople')
                ->orderBy('name')
                ->paginate(50),
        ]);
    }

    protected function churchesWithoutPastorView(Request $request, SeniorPastorMatcher $matcher): View
    {
        $reviewFilter = in_array($request->query('review'), ['all', 'reviewed'], true)
            ? $request->query('review')
            : 'unresolved';
        $search = trim((string) $request->query('search', ''));
        $state = strtoupper(trim((string) $request->query('state', '')));
        $hasPeople = (string) $request->query('has_people', '');

        $churches = $this->churchesWithoutPastorQuery($reviewFilter)
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->when($state !== '', fn (Builder $query) => $query->where('address_state', $state))
            ->when($hasPeople === 'yes', fn (Builder $query) => $query->has('homePeople'))
            ->when($hasPeople === 'no', fn (Builder $query) => $query->doesntHave('homePeople'))
            ->with([
                'externalReferences',
                'dataQualityReviews' => fn ($query) => $query
                    ->where('issue_key', ChurchDataQualityReview::ISSUE_MISSING_SENIOR_PASTOR)
                    ->with('decidedBy:id,name'),
            ])
            ->withCount('homePeople')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $churches->setCollection($churches->getCollection()->map(function (Church $church) use ($matcher): array {
            $candidates = $matcher->candidates($church);

            return [
                'church' => $church,
                'report' => $matcher->analyze($church, $candidates),
                'candidates' => $this->seniorPastorCandidateDetails($church, $candidates),
                'review' => $church->dataQualityReviews->first(),
            ];
        }));

        return view('admin.data-quality.church-senior-pastor-list', [
            'title' => 'Churches with no linked senior pastor',
            'churches' => $churches,
            'reviewFilter' => $reviewFilter,
            'filters' => [
                'search' => $search,
                'state' => $state,
                'has_people' => $hasPeople,
            ],
            'unresolvedCount' => $this->churchesWithoutPastorQuery()->count(),
            'reviewedCount' => $this->churchesWithoutPastorQuery('reviewed')->count(),
            'tabs' => $this->dataQualityTabs('churches'),
        ]);
    }

    protected function seniorPastorCandidateDetails(Church $church, Collection $candidates): Collection
    {
        return $candidates->map(function (Person $person) use ($church): array {
            $affiliation = $person->churchAffiliations->first();
            $signals = collect();

            if ($affiliation?->role === 'pastor' && $affiliation->is_current) {
                $signals->push('Current Pastor affiliation');
            }

            if ($person->ministryProfile?->primary_role === 'pastor') {
                $signals->push('Pastor ministry profile');
            }

            if ($person->personRoles->contains('role', 'Pastor')) {
                $signals->push('Pastor role');
            }

            return [
                'id' => $person->id,
                'name' => $person->full_name,
                'email' => $person->email,
                'phone' => $person->formatted_phone,
                'affiliation_title' => $affiliation?->title,
                'affiliation_role' => $affiliation?->role,
                'affiliation_is_primary' => (bool) $affiliation?->is_primary,
                'ministry_role' => $person->ministryProfile?->primary_role,
                'roles' => $person->personRoles->pluck('role')->values()->all(),
                'signals' => $signals->unique()->values()->all(),
                'pipedrive_id' => $person->externalReferences->firstWhere('source', 'pipedrive')?->external_id,
                'home_church_matches' => (int) $person->home_church_id === (int) $church->id,
            ];
        })->values();
    }

    protected function dataQualityTabs(?string $active = null, ?array $duplicateSummary = null, ?int $overviewCount = null): array
    {
        $duplicateSummary ??= app(PersonDuplicateFinder::class)->summary();

        return [
            [
                'key' => 'overview',
                'name' => 'Overview',
                'description' => 'All data quality issues.',
                'count' => $overviewCount ?? collect($this->overviewCategories($duplicateSummary))->sum('count'),
                'route' => route('admin.data-quality.index'),
                'active' => $active === 'overview' || ($active === null && request()->routeIs('admin.data-quality.index')),
            ],
            [
                'key' => 'duplicates',
                'name' => 'Duplicates',
                'description' => 'Compare and merge likely duplicate people.',
                'count' => $duplicateSummary['groups'],
                'route' => route('admin.data-quality.duplicates.index'),
                'active' => $active === 'duplicates' || ($active === null && request()->routeIs('admin.data-quality.duplicates.*')),
            ],
            [
                'key' => 'no-church',
                'name' => 'No Church',
                'description' => 'People missing both home church and affiliations.',
                'count' => $this->peopleWithoutChurchQuery()->count(),
                'route' => route('admin.data-quality.no-church'),
                'active' => $active === 'no-church' || ($active === null && request()->routeIs('admin.data-quality.no-church')),
            ],
            [
                'key' => 'churches',
                'name' => 'Churches',
                'description' => 'Review missing senior-pastor links.',
                'count' => $this->churchesWithoutPastorQuery()->count(),
                'route' => route('admin.data-quality.show', 'churches-without-pastor'),
                'active' => $active === 'churches' || ($active === null && request()->route('category') === 'churches-without-pastor'),
            ],
            [
                'key' => 'phones',
                'name' => 'Phones',
                'description' => 'Classify legacy person phone numbers.',
                'count' => PersonPhoneReview::query()->where('status', PersonPhoneReview::STATUS_PENDING)->count(),
                'route' => route('admin.data-quality.phone-reviews.index'),
                'active' => $active === 'phones' || ($active === null && request()->routeIs('admin.data-quality.phone-reviews.*')),
            ],
        ];
    }

    protected function overviewCategories(?array $duplicateSummary = null): array
    {
        $duplicateSummary ??= app(PersonDuplicateFinder::class)->summary();

        return [
            [
                'key' => 'people-without-roles',
                'label' => 'People with no roles assigned',
                'count' => $this->peopleWithoutRolesQuery()->count(),
                'href' => route('admin.data-quality.show', 'people-without-roles'),
            ],
            [
                'key' => 'people-without-contact',
                'label' => 'People with no email and no phone',
                'count' => $this->peopleWithoutContactQuery()->count(),
                'href' => route('admin.data-quality.show', 'people-without-contact'),
            ],
            [
                'key' => 'people-without-church',
                'label' => 'People with no church',
                'count' => $this->peopleWithoutChurchQuery()->count(),
                'href' => route('admin.data-quality.no-church'),
            ],
            [
                'key' => 'recruiting-without-hs-grad-year',
                'label' => 'People with recruiting status but no HS grad year',
                'count' => $this->recruitingWithoutHsGradYearQuery()->count(),
                'href' => route('admin.data-quality.show', 'recruiting-without-hs-grad-year'),
            ],
            [
                'key' => 'recruiting-missing-stage',
                'label' => 'Recruiting profiles with missing stage',
                'count' => $this->recruitingMissingStageQuery()->count(),
                'href' => route('recruiting.index', ['interest_levels' => ['__missing_stage']]),
            ],
            [
                'key' => 'possible-duplicates',
                'label' => 'Possible duplicates',
                'count' => $duplicateSummary['groups'],
                'href' => route('admin.data-quality.duplicates.index'),
            ],
            [
                'key' => 'churches-without-pastor',
                'label' => 'Churches with no linked senior pastor',
                'count' => $this->churchesWithoutPastorQuery()->count(),
                'href' => route('admin.data-quality.show', 'churches-without-pastor'),
                'description' => 'Review candidates, legacy pastor names, and unresolved churches.',
            ],
            [
                'key' => 'churches-without-people',
                'label' => 'Churches with no people',
                'count' => $this->churchesWithoutPeopleQuery()->count(),
                'href' => route('admin.data-quality.show', 'churches-without-people'),
            ],
        ];
    }

    protected function fieldComparisons(Person $survivor, Person $duplicate): array
    {
        return collect(PersonMergeService::fieldDefinitions())
            ->map(function (array $field) use ($survivor, $duplicate) {
                $key = $field['key'];
                $survivorValue = $survivor->getAttribute($key);
                $duplicateValue = $duplicate->getAttribute($key);
                $same = $this->normalizedFieldValue($survivorValue) === $this->normalizedFieldValue($duplicateValue);
                $recommendedSource = $this->blankFieldValue($survivorValue) && ! $this->blankFieldValue($duplicateValue)
                    ? 'duplicate'
                    : 'survivor';

                return array_merge($field, [
                    'survivor_value' => $this->displayFieldValue($survivor, $key),
                    'duplicate_value' => $this->displayFieldValue($duplicate, $key),
                    'same' => $same,
                    'recommended_source' => $recommendedSource,
                ]);
            })
            ->reject(fn (array $field) => $field['same'])
            ->groupBy('section')
            ->all();
    }

    protected function relationSummary(Person $person): array
    {
        return [
            'roles' => $person->personRoles->count(),
            'tags' => (int) $person->tags_count,
            'notes' => (int) $person->notes_count,
            'activities' => (int) $person->activity_targets_count,
            'church_affiliations' => (int) $person->church_affiliations_count,
            'households' => (int) $person->household_memberships_count,
            'event_attendances' => (int) $person->event_attendances_count,
            'event_speakers' => (int) $person->event_speakers_count,
            'external_refs' => (int) $person->external_references_count,
        ];
    }

    protected function duplicateListConflictFields(array $group): array
    {
        $people = $group['people'];
        $fields = [
            [
                'key' => 'email',
                'label' => 'Email',
                'value' => fn (Person $person) => $person->email ?: 'Blank',
                'normal' => fn (Person $person) => strtolower(trim((string) $person->email)),
            ],
            [
                'key' => 'phone',
                'label' => 'Preferred / personal phone',
                'value' => fn (Person $person) => $person->formatted_phone ?: 'Blank',
                'normal' => fn (Person $person) => preg_replace('/\D+/', '', (string) $person->phone),
            ],
            [
                'key' => 'mobile_phone',
                'label' => 'Mobile phone',
                'value' => fn (Person $person) => PersonPhone::format($person->getAttribute('mobile_phone')) ?: 'Blank',
                'normal' => fn (Person $person) => PersonPhone::normalize($person->getAttribute('mobile_phone')) ?: '',
            ],
            [
                'key' => 'home_phone',
                'label' => 'Home phone',
                'value' => fn (Person $person) => PersonPhone::format($person->getAttribute('home_phone')) ?: 'Blank',
                'normal' => fn (Person $person) => PersonPhone::normalize($person->getAttribute('home_phone')) ?: '',
            ],
            [
                'key' => 'preferred_phone_type',
                'label' => 'Preferred phone type',
                'value' => fn (Person $person) => filled($person->getAttribute('preferred_phone_type')) ? ucfirst($person->getAttribute('preferred_phone_type')) : 'Blank',
                'normal' => fn (Person $person) => (string) $person->getAttribute('preferred_phone_type'),
            ],
            [
                'key' => 'church',
                'label' => 'Church',
                'value' => fn (Person $person) => $person->homeChurch?->shortened_name ?: 'Blank',
                'normal' => fn (Person $person) => (string) ($person->home_church_id ?: ''),
            ],
            [
                'key' => 'profiles',
                'label' => 'Profiles',
                'value' => fn (Person $person) => collect($person->profileSummaries())->pluck('label')->join(', ') ?: 'None',
                'normal' => fn (Person $person) => collect($person->profileSummaries())->pluck('label')->sort()->values()->join('|'),
            ],
            [
                'key' => 'roles',
                'label' => 'Related: Roles',
                'value' => fn (Person $person) => number_format($person->personRoles->count()),
                'normal' => fn (Person $person) => (string) $person->personRoles->count(),
            ],
            [
                'key' => 'tags',
                'label' => 'Related: Tags',
                'value' => fn (Person $person) => number_format((int) $person->tags_count),
                'normal' => fn (Person $person) => (string) ((int) $person->tags_count),
            ],
            [
                'key' => 'notes',
                'label' => 'Related: Notes',
                'value' => fn (Person $person) => number_format((int) $person->notes_count),
                'normal' => fn (Person $person) => (string) ((int) $person->notes_count),
            ],
            [
                'key' => 'activities',
                'label' => 'Related: Activities',
                'value' => fn (Person $person) => number_format((int) $person->activity_targets_count),
                'normal' => fn (Person $person) => (string) ((int) $person->activity_targets_count),
            ],
            [
                'key' => 'church_affiliations',
                'label' => 'Related: Church affiliations',
                'value' => fn (Person $person) => number_format((int) $person->church_affiliations_count),
                'normal' => fn (Person $person) => (string) ((int) $person->church_affiliations_count),
            ],
            [
                'key' => 'households',
                'label' => 'Related: Households',
                'value' => fn (Person $person) => number_format((int) $person->household_memberships_count),
                'normal' => fn (Person $person) => (string) ((int) $person->household_memberships_count),
            ],
            [
                'key' => 'event_attendances',
                'label' => 'Related: Event attendance',
                'value' => fn (Person $person) => number_format((int) $person->event_attendances_count),
                'normal' => fn (Person $person) => (string) ((int) $person->event_attendances_count),
            ],
            [
                'key' => 'event_speakers',
                'label' => 'Related: Event speakers',
                'value' => fn (Person $person) => number_format((int) $person->event_speakers_count),
                'normal' => fn (Person $person) => (string) ((int) $person->event_speakers_count),
            ],
            [
                'key' => 'external_refs',
                'label' => 'Related: External refs',
                'value' => fn (Person $person) => number_format((int) $person->external_references_count),
                'normal' => fn (Person $person) => (string) ((int) $person->external_references_count),
            ],
        ];

        return collect($fields)
            ->map(function (array $field) use ($people) {
                $values = $people->mapWithKeys(fn (Person $person) => [$person->id => $field['value']($person)]);
                $normalValues = $people
                    ->map(fn (Person $person) => trim((string) $field['normal']($person)))
                    ->unique()
                    ->values();

                return [
                    'key' => $field['key'],
                    'label' => $field['label'],
                    'values' => $values->all(),
                    'conflict' => $normalValues->count() > 1,
                ];
            })
            ->where('conflict', true)
            ->values()
            ->all();
    }

    protected function displayFieldValue(Person $person, string $key): string
    {
        $value = $person->getAttribute($key);

        return match ($key) {
            'home_church_id' => $person->homeChurch?->display_name ?: 'Blank',
            'spouse_id' => $person->spouse?->full_name ?: 'Blank',
            'phone' => $person->formatted_phone ?: 'Blank',
            'mobile_phone', 'home_phone' => PersonPhone::format($value) ?: 'Blank',
            'preferred_phone_type' => filled($value) ? ucfirst((string) $value) : 'Blank',
            'birthday', 'last_contacted_at', 'last_engagement_at', 'last_timeline_at' => $value ? $value->format('M j, Y') : 'Blank',
            'mailing_list', 'is_minor', 'searchable' => $value ? 'Yes' : 'No',
            'unsubscribe' => collect($value)->filter()->isNotEmpty() ? collect($value)->map(fn ($flag, $key) => is_string($key) ? $key : $flag)->join(', ') : 'Blank',
            default => filled($value) ? (string) $value : 'Blank',
        };
    }

    protected function normalizedFieldValue(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_array($value)) {
            return collect($value)->sortKeys()->toJson();
        }

        return trim((string) $value);
    }

    protected function blankFieldValue(mixed $value): bool
    {
        if (is_array($value)) {
            return collect($value)->filter()->isEmpty();
        }

        return $value === null || $value === '';
    }

    protected function peopleWithoutRolesQuery(): Builder
    {
        return Person::query()->doesntHave('personRoles');
    }

    protected function peopleWithoutContactQuery(): Builder
    {
        return Person::query()
            ->where(function (Builder $query) {
                $query->whereNull('email')->orWhere('email', '');
            })
            ->where(function (Builder $query) {
                $query->whereNull('phone')->orWhere('phone', '');
            });
    }

    protected function peopleWithoutChurchQuery(): Builder
    {
        return Person::query()
            ->doesntHave('churchAffiliations')
            ->whereNull('home_church_id');
    }

    protected function recruitingWithoutHsGradYearQuery(): Builder
    {
        return Person::query()
            ->whereHas('recruitingProfile', fn (Builder $query) => $query->active()->whereNull('hs_grad_year'));
    }

    protected function recruitingMissingStageQuery(): Builder
    {
        return Person::query()
            ->whereHas('recruitingProfile', fn (Builder $query) => $query->active()->whereNull('engagement_stage'));
    }

    protected function possibleDuplicatesQuery(): Builder
    {
        $duplicateNames = DB::table('people')
            ->select('first_name', 'last_name')
            ->groupBy('first_name', 'last_name')
            ->havingRaw('COUNT(*) > 1');

        return Person::query()
            ->joinSub($duplicateNames, 'duplicate_names', function ($join) {
                $join->on('people.first_name', '=', 'duplicate_names.first_name')
                    ->on('people.last_name', '=', 'duplicate_names.last_name');
            })
            ->select('people.*');
    }

    protected function churchesWithoutPastorQuery(string $reviewFilter = 'unresolved'): Builder
    {
        return Church::query()
            ->whereNull('senior_pastor_id')
            ->when($reviewFilter === 'unresolved', fn (Builder $query) => $query->whereDoesntHave('dataQualityReviews', fn (Builder $reviewQuery) => $reviewQuery->where('issue_key', ChurchDataQualityReview::ISSUE_MISSING_SENIOR_PASTOR)))
            ->when($reviewFilter === 'reviewed', fn (Builder $query) => $query->whereHas('dataQualityReviews', fn (Builder $reviewQuery) => $reviewQuery->where('issue_key', ChurchDataQualityReview::ISSUE_MISSING_SENIOR_PASTOR)));
    }

    protected function churchesWithoutPeopleQuery(): Builder
    {
        return Church::query()
            ->doesntHave('homePeople')
            ->doesntHave('affiliations');
    }
}
