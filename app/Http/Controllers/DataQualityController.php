<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use App\Models\PersonDuplicateDecision;
use App\Services\PersonDuplicateFinder;
use App\Services\PersonMergeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
        $merger->merge($survivor, $duplicate, $validated['field_sources'] ?? [], $request->user());

        return redirect()->route('admin.data-quality.duplicates.index')
            ->with('status', $duplicate->full_name.' was merged into '.$survivor->full_name.'.');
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

    public function show(string $category): View|RedirectResponse
    {
        return match ($category) {
            'people-without-roles' => $this->peopleListView($category, 'People with no roles assigned', $this->peopleWithoutRolesQuery()),
            'people-without-contact' => $this->peopleListView($category, 'People with no email and no phone', $this->peopleWithoutContactQuery()),
            'people-without-church' => redirect()->route('admin.data-quality.no-church'),
            'recruiting-without-hs-grad-year' => $this->peopleListView($category, 'People with recruiting status but no HS grad year', $this->recruitingWithoutHsGradYearQuery()),
            'possible-duplicates' => redirect()->route('admin.data-quality.duplicates.index'),
            'churches-without-pastor' => $this->churchListView($category, 'Churches with no pastor name', $this->churchesWithoutPastorQuery()),
            'churches-without-people' => $this->churchListView($category, 'Churches with no people', $this->churchesWithoutPeopleQuery()),
            default => abort(404),
        };
    }

    protected function peopleListView(string $category, string $title, Builder $query, ?string $activeTab = null): View
    {
        return view('admin.data-quality.people-list', [
            'title' => $title,
            'category' => $category,
            'tabs' => $this->dataQualityTabs($activeTab),
            'people' => $query->with(['homeChurch', 'personRoles', 'recruitingProfile'])->orderBy('people.last_name')->orderBy('people.first_name')->paginate(50),
        ]);
    }

    protected function churchListView(string $category, string $title, Builder $query): View
    {
        return view('admin.data-quality.church-list', [
            'title' => $title,
            'category' => $category,
            'tabs' => $this->dataQualityTabs(),
            'churches' => $query->withCount('homePeople')->orderBy('name')->paginate(50),
        ]);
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
                'label' => 'Churches with no pastor name',
                'count' => $this->churchesWithoutPastorQuery()->count(),
                'href' => route('admin.data-quality.show', 'churches-without-pastor'),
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
            ->groupBy('section')
            ->all();
    }

    protected function relationSummary(Person $person): array
    {
        return [
            'roles' => $person->personRoles->count(),
            'tags' => $person->tags->count(),
            'notes' => DB::table('notes')->where('notable_type', Person::class)->where('notable_id', $person->id)->count(),
            'activities' => DB::table('activity_targets')->where('target_type', Person::class)->where('target_id', $person->id)->count(),
            'church_affiliations' => DB::table('church_affiliations')->where('person_id', $person->id)->count(),
            'households' => DB::table('household_members')->where('person_id', $person->id)->count(),
            'event_attendances' => DB::table('event_attendances')->where('person_id', $person->id)->count(),
            'event_speakers' => DB::table('event_speakers')->where('person_id', $person->id)->count(),
            'external_refs' => DB::table('external_references')->where('referencable_type', Person::class)->where('referencable_id', $person->id)->count(),
        ];
    }

    protected function displayFieldValue(Person $person, string $key): string
    {
        $value = $person->getAttribute($key);

        return match ($key) {
            'home_church_id' => $person->homeChurch?->display_name ?: 'Blank',
            'spouse_id' => $person->spouse?->full_name ?: 'Blank',
            'phone' => $person->formatted_phone ?: 'Blank',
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

    protected function churchesWithoutPastorQuery(): Builder
    {
        return Church::query()
            ->where(function (Builder $query) {
                $query->whereNull('pastor')->orWhere('pastor', '');
            });
    }

    protected function churchesWithoutPeopleQuery(): Builder
    {
        return Church::query()
            ->doesntHave('homePeople')
            ->doesntHave('affiliations');
    }
}
