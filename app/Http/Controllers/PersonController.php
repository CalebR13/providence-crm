<?php

namespace App\Http\Controllers;

use App\Models\AcademicProfile;
use App\Models\Campaign;
use App\Models\Church;
use App\Models\EmailBroadcast;
use App\Models\EventYear;
use App\Models\Person;
use App\Models\RecruitingProfile;
use App\Models\SegmentScope;
use App\Models\Tag;
use App\Models\User;
use App\Services\CampaignEnrollmentService;
use App\Services\PersonActivityProjection;
use App\Services\PersonHistoryRecorder;
use App\Services\SeniorPastorAssignmentService;
use App\Support\PermissionCatalog;
use App\Support\PersonPhone;
use App\Support\PersonTimeline;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PersonController extends Controller
{
    protected const UNASSIGNED_RECRUITER_FILTER = '__unassigned';

    protected const OLDER_HS_GRAD_YEAR_CUTOFF = 2019;

    protected const HS_GRAD_YEAR_GROUP_OLDER = 'older';

    protected const HS_GRAD_YEAR_GROUP_MISSING = 'missing';

    public function index(Request $request): View
    {
        $resource = 'people';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->peopleColumns($request->user());
        $defaultColumns = ['name', 'profiles', 'tags', 'home_church', 'email', 'phone'];
        $sortableColumns = $this->peopleSortableColumns($request->user());

        $filters = $this->resolvePeopleFilters($request, $currentView);
        $selectedColumns = $this->resolveColumns($request, $availableColumns, $defaultColumns, $currentView);
        $sort = $this->resolveSort($request, $sortableColumns, 'created_at', 'desc', $currentView);

        $query = Person::query()->visibleToUser($request->user())->with([
            'homeChurch:id,name,senior_pastor_id,address_city,address_state',
            'homeChurch.seniorPastor:id,first_name,last_name',
            'personRoles:id,person_id,role',
            'recruitingProfile:id,person_id,engagement_stage,hs_grad_year,origin,recruited_church_id,inactive_at,inactive_reason',
            'academicProfile:id,person_id,student_status,pbc_grad_year,completion_status',
            'ministryProfile:id,person_id,primary_role',
            'guestSpeakerProfile:id,person_id',
            'churchAffiliations:id,person_id,church_id,role,is_current,is_primary',
            'tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status'),
        ])->withCount([
            'eventSpeakers as used_speaker_event_count' => fn (Builder $query) => $query->whereIn('status', ['confirmed', 'pending']),
        ]);
        $selectedChurches = $this->selectedFilterChurches($filters);

        return view('people.index', array_merge([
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
            'exportColumns' => $this->exportColumnOptions($this->peopleExportColumns($request->user())),
            'sortableColumns' => $sortableColumns,
            'sort' => $sort,
            'density' => $this->resolveTableDensity($request, $resource),
            'densityCookieName' => $this->tableDensityCookieName($request, $resource),
            'savedViews' => $this->savedViewsFor($request, $resource),
            'currentView' => $currentView,
            'systemViews' => $this->peopleSystemViews($request->user()),
            'selectedChurches' => $selectedChurches,
            'selectedRecruiters' => $this->selectedFilterRecruiters($filters),
            'unassignedRecruiterFilterValue' => self::UNASSIGNED_RECRUITER_FILTER,
            'tagOptions' => Tag::query()
                ->active()
                ->forScope(Tag::SCOPE_PERSON)
                ->orderBy('name')
                ->get(['id', 'name']),
            'profileOptions' => $this->peopleProfileOptions($request->user()),
            'interestLevels' => Person::INTEREST_LEVELS,
            'recruiterOptions' => $this->recruiterOptions(),
            'hsGradYears' => Person::query()
                ->visibleToUser($request->user())
                ->join('recruiting_profiles', 'recruiting_profiles.person_id', '=', 'people.id')
                ->whereNotNull('recruiting_profiles.hs_grad_year')
                ->where('recruiting_profiles.hs_grad_year', '>', self::OLDER_HS_GRAD_YEAR_CUTOFF)
                ->distinct()
                ->orderByDesc('recruiting_profiles.hs_grad_year')
                ->pluck('recruiting_profiles.hs_grad_year'),
            'hsGradYearGroupOptions' => [
                self::HS_GRAD_YEAR_GROUP_OLDER => self::OLDER_HS_GRAD_YEAR_CUTOFF.' & earlier',
                self::HS_GRAD_YEAR_GROUP_MISSING => 'No grad year',
            ],
            'gradYearGradeHints' => collect(range(7, 13))
                ->mapWithKeys(fn (int $grade) => [$this->gradYearForGrade($grade) => $this->gradeLabel($grade)])
                ->all(),
            'majors' => Person::MAJORS_OF_INTEREST,
            'ministryRoleOptions' => collect(Person::MINISTRY_ROLE_OPTIONS)->except('member')->all(),
            'eventOptions' => EventYear::query()
                ->with('event:id,name')
                ->orderByDesc('starts_at')
                ->orderByDesc('year')
                ->orderBy('name')
                ->get(['id', 'event_id', 'year', 'name', 'starts_at']),
            'campaignOptions' => Campaign::query()
                ->orderByRaw("status = 'active' desc")
                ->orderBy('name')
                ->get(['id', 'name', 'status']),
            'origins' => Person::ORIGINS,
            'states' => Church::query()
                ->whereHas('homePeople', fn (Builder $query) => $query->visibleToUser($request->user()))
                ->whereNotNull('address_state')
                ->where('address_state', '!=', '')
                ->distinct()
                ->orderBy('address_state')
                ->pluck('address_state'),
        ], $this->campaignEnrollmentOptions($request)));
    }

    public function churchOptions(Request $request): View
    {
        $filters = $this->resolvePeopleFilters($request);
        $query = trim((string) $request->query('q', ''));

        return view('segments._church-filter-options', [
            'churches' => $this->activePeopleChurchOptions($query, collect($filters['home_church_ids']), $request->user()),
            'selectedChurchIds' => collect($filters['home_church_ids'])->map(fn (mixed $id) => (string) $id),
            'churchStatus' => $filters['church_status'],
            'query' => $query,
            'searchUrl' => route('people.church-options'),
            'fieldIdPrefix' => 'people_church_filter',
            'clearEvent' => 'clear-people-churches',
            'countAttribute' => 'active_person_count',
            'countLabel' => 'person',
            'emptyMessage' => mb_strlen($query) < 2 ? 'Type at least 2 letters to search churches.' : 'No churches match this search.',
        ]);
    }

    public function bulkEmails(Request $request): JsonResponse
    {
        $filters = $this->resolvePeopleFilters($request);
        $excludedIds = collect($request->input('exclude_ids', []))
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $emails = $this->applyIndexFilters(Person::query()->visibleToUser($request->user()), $filters)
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
        $filters = $this->resolvePeopleFilters($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $exportColumns = $this->resolveExportColumns($request, $this->peopleExportColumns($request->user()), ['name', 'profiles', 'tags', 'home_church', 'email', 'phone']);
        $query = Person::query()->visibleToUser($request->user())->with([
            'homeChurch',
            'personRoles',
            'recruitingProfile.recruiter',
            'recruitingProfile.recruitedChurch',
            'academicProfile',
            'ministryProfile',
            'guestSpeakerProfile',
            'churchAffiliations',
            'externalReferences',
            'tags' => fn ($query) => $query->active(),
        ]);

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyIndexFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            $query->whereKey($ids->all());
        }

        return $this->streamCsvExport(
            $query,
            $exportColumns,
            'people-export-'.now()->format('Y-m-d-His').'.csv',
            fn (Builder $query) => $query->orderBy('last_name')->orderBy('first_name')
        );
    }

    public function bulkBroadcast(Request $request): RedirectResponse
    {
        $filters = $this->resolvePeopleFilters($request);
        $query = $this->bulkSelectionQuery(
            $request,
            Person::query()->visibleToUser($request->user()),
            fn (Builder $query) => $this->applyIndexFilters($query, $filters),
        );

        return $this->startBroadcast($request, EmailBroadcast::SOURCE_PEOPLE, $this->bulkBroadcastSummary($request), $query);
    }

    public function bulkApplyTag(Request $request): RedirectResponse
    {
        $filters = $this->resolvePeopleFilters($request);
        $validated = $this->validateBulkApplyTagRequest($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->visibleToUser($request->user());

        if ($validated['selection_mode'] === 'all') {
            $query = $this->applyIndexFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            if ($ids->isEmpty()) {
                return back()->withErrors(['selection' => 'Select at least one person.']);
            }

            $query->whereKey($ids->all());
        }

        $tag = Tag::query()->active()->forScope(Tag::SCOPE_PERSON)->findOrFail((int) $validated['bulk_tag_id']);
        $updated = $this->applyBulkTagToPeople($query, $tag, $request->user());

        return back()->with('status', $this->bulkApplyTagStatus($tag, $updated));
    }

    public function bulkCampaign(Request $request, CampaignEnrollmentService $service): RedirectResponse
    {
        $filters = $this->resolvePeopleFilters($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->visibleToUser($request->user());

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyIndexFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            abort_if($ids->isEmpty(), 422, 'Select at least one person.');
            $query->whereKey($ids->all());
        }

        return $this->enrollPeopleInCampaign($request, $query, $service);
    }

    protected function peopleFilterDefaults(): array
    {
        return [
            'search' => '',
            'tag_ids' => [],
            'profiles' => [],
            'home_church_ids' => [],
            'church_status' => '',
            'states' => [],
            'origin' => '',
            'interest_levels' => [],
            'recruiter_ids' => [],
            'hs_grad_years' => [],
            'hs_grad_year_groups' => [],
            'majors' => [],
            'gender' => '',
            'age_min' => '',
            'age_max' => '',
            'ministry_role' => [],
            'event_year_ids' => [],
            'campaign_ids' => [],
            'has_email' => '',
            'has_phone' => '',
        ];
    }

    protected function resolvePeopleFilters(Request $request, mixed $view = null): array
    {
        $filters = $this->resolveFilters($request, $this->peopleFilterDefaults(), $view);
        $filters['tag_ids'] = $this->normalizedIntegerSet($filters['tag_ids']);
        $filters['home_church_ids'] = $this->normalizedIntegerSet($filters['home_church_ids']);
        $filters['church_status'] = in_array($filters['church_status'], ['has', 'none'], true) ? $filters['church_status'] : '';

        if ($filters['church_status'] === 'none') {
            $filters['home_church_ids'] = [];
        }

        $filters['profiles'] = $this->normalizedStringSet($filters['profiles'], array_keys($this->peopleProfileOptions($request->user())));
        $filters['states'] = collect($filters['states'])->map(fn (mixed $state) => trim((string) $state))->filter()->unique()->values()->all();
        $filters['origin'] = in_array($filters['origin'], Person::ORIGINS, true) ? $filters['origin'] : '';
        $filters['interest_levels'] = $this->normalizedStringSet(
            collect($filters['interest_levels'])->map(fn (mixed $level) => Person::normalizeInterestLevel((string) $level))->filter()->all(),
            Person::INTEREST_LEVELS
        );
        $filters['recruiter_ids'] = collect($filters['recruiter_ids'])
            ->filter(fn (mixed $id) => (string) $id === self::UNASSIGNED_RECRUITER_FILTER || $this->positiveInteger($id) !== null)
            ->map(fn (mixed $id) => (string) $id === self::UNASSIGNED_RECRUITER_FILTER ? self::UNASSIGNED_RECRUITER_FILTER : (string) $this->positiveInteger($id))
            ->unique()
            ->values()
            ->all();
        $filters['hs_grad_years'] = $this->normalizedIntegerSet($filters['hs_grad_years']);
        $filters['hs_grad_year_groups'] = $this->normalizedStringSet($filters['hs_grad_year_groups'], [
            self::HS_GRAD_YEAR_GROUP_OLDER,
            self::HS_GRAD_YEAR_GROUP_MISSING,
        ]);
        $filters['majors'] = $this->normalizedStringSet($filters['majors'], Person::MAJORS_OF_INTEREST);
        $filters['gender'] = in_array($filters['gender'], Person::GENDERS, true) ? $filters['gender'] : '';
        $filters['age_min'] = $this->positiveInteger($filters['age_min']) !== null ? (string) $this->positiveInteger($filters['age_min']) : '';
        $filters['age_max'] = $this->positiveInteger($filters['age_max']) !== null ? (string) $this->positiveInteger($filters['age_max']) : '';
        $filters['ministry_role'] = $this->normalizedStringSet(
            $filters['ministry_role'],
            array_values(array_diff(array_keys(Person::MINISTRY_ROLE_OPTIONS), ['member']))
        );
        $filters['event_year_ids'] = $this->normalizedIntegerSet($filters['event_year_ids']);
        $filters['campaign_ids'] = $this->normalizedIntegerSet($filters['campaign_ids']);
        $filters['has_email'] = in_array($filters['has_email'], ['yes', 'no'], true) ? $filters['has_email'] : '';
        $filters['has_phone'] = in_array($filters['has_phone'], ['yes', 'no'], true) ? $filters['has_phone'] : '';

        return $filters;
    }

    protected function selectedFilterChurches(array $filters)
    {
        $ids = collect($filters['home_church_ids'])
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

    protected function activePeopleChurchOptions(string $search = '', ?Collection $selectedIds = null, ?User $user = null): Collection
    {
        $selectedIds = ($selectedIds ?? collect())
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
        $tokens = $this->searchTokens($search);

        if ($tokens === [] && $selectedIds->isEmpty()) {
            return collect();
        }

        return Church::query()
            ->select(['id', 'name', 'address_city', 'address_state'])
            ->withCount(['homePeople as active_person_count' => fn (Builder $query) => $user ? $query->visibleToUser($user) : $query])
            ->whereHas('homePeople', fn (Builder $query) => $user ? $query->visibleToUser($user) : $query)
            ->when($tokens !== [], function (Builder $query) use ($tokens, $selectedIds): void {
                $query->where(function (Builder $query) use ($tokens, $selectedIds): void {
                    $query->where(function (Builder $query) use ($tokens): void {
                        foreach ($tokens as $token) {
                            $like = '%'.$token.'%';

                            $query->where(function (Builder $term) use ($like): void {
                                $term
                                    ->where('name', 'like', $like)
                                    ->orWhere('address_city', 'like', $like)
                                    ->orWhere('address_state', 'like', $like);
                            });
                        }
                    });

                    if ($selectedIds->isNotEmpty()) {
                        $query->orWhereIn('id', $selectedIds->all());
                    }
                });
            })
            ->when($tokens === [] && $selectedIds->isNotEmpty(), fn (Builder $query) => $query->whereIn('id', $selectedIds->all()))
            ->when($selectedIds->isNotEmpty(), fn (Builder $query) => $query->orderByRaw('CASE WHEN id IN ('.$selectedIds->join(',').') THEN 0 ELSE 1 END'))
            ->orderBy('name')
            ->limit(25 + $selectedIds->count())
            ->get();
    }

    private function searchTokens(string $query): array
    {
        if (mb_strlen($query) < 2) {
            return [];
        }

        return collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($query)) ?: [])
            ->map(fn (string $token) => trim($token))
            ->filter(fn (string $token) => mb_strlen($token) >= 2)
            ->values()
            ->all();
    }

    protected function selectedFilterRecruiters(array $filters): Collection
    {
        $ids = $this->normalizedIntegerSet($filters['recruiter_ids']);

        if ($ids === []) {
            return collect();
        }

        return User::query()
            ->whereKey($ids)
            ->get(['id', 'name', 'email'])
            ->keyBy('id');
    }

    protected function peopleProfileOptions(?User $user = null): array
    {
        $options = [
            'recruiting' => ['label' => 'Recruiting', 'tone' => 'recruiting'],
            'ministry' => ['label' => 'Ministry', 'tone' => 'ministry'],
            'academic' => ['label' => 'Academic', 'tone' => 'academic'],
            'guest_speaker' => ['label' => 'Guest Speaker', 'tone' => 'speaker'],
            'none' => ['label' => 'No Profile', 'tone' => 'none'],
        ];

        if (! $user || $user->isSystemAdmin()) {
            return $options;
        }

        return collect($options)
            ->filter(fn (array $option, string $key) => match ($key) {
                'recruiting' => $user->canAccessSegment(SegmentScope::RECRUITING),
                'academic' => $user->canAccessSegment(SegmentScope::ACADEMIC),
                'ministry' => $user->canAccessSegment(SegmentScope::MINISTRY),
                'guest_speaker' => $user->canAccessSegment(SegmentScope::GUEST_SPEAKERS),
                'none' => $user->canAccessAnySegment(SegmentScope::keys()),
            })
            ->all();
    }

    protected function selectedIds(Request $request, string $key): Collection
    {
        return collect($request->input($key, []))
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
    }

    protected function peopleColumns(User $user): array
    {
        return collect([
            'name' => 'Name',
            'gender' => 'Gender',
            'age' => 'Age',
            'profiles' => 'Profiles',
            'tags' => 'Tags',
            'ministry_role' => $user->canAccessSegment(SegmentScope::MINISTRY) ? 'Ministry Role' : null,
            'home_church' => 'Church',
            'email' => 'Email',
            'phone' => 'Phone',
            'hs_grad_year' => $user->canAccessSegment(SegmentScope::RECRUITING) ? 'HS Grad' : null,
            'pbc_grad_year' => $user->canAccessSegment(SegmentScope::ACADEMIC) ? 'PBC Grad' : null,
            'origin' => $user->canAccessSegment(SegmentScope::RECRUITING) ? 'Origin' : null,
            'updated_at' => 'Updated',
        ])->filter()->all();
    }

    protected function peopleExportColumns(User $user): array
    {
        $columns = [
            'Identity' => [
                'id' => ['label' => 'ID', 'value' => fn (Person $person) => $person->id],
                'name' => ['label' => 'Full Name', 'value' => fn (Person $person) => $person->full_name],
                'full_name_reversed' => ['label' => 'Full Name Reversed', 'value' => fn (Person $person) => collect([$person->last_name, $person->first_name])->filter()->join(', ')],
                'first_name' => ['label' => 'First Name', 'value' => fn (Person $person) => $person->first_name],
                'legal_first_name' => ['label' => 'Legal First Name', 'value' => fn (Person $person) => $person->legal_first_name],
                'last_name' => ['label' => 'Last Name', 'value' => fn (Person $person) => $person->last_name],
                'gender' => ['label' => 'Gender', 'value' => fn (Person $person) => $this->csvTitle($person->gender)],
                'birthday' => ['label' => 'Birthday', 'value' => fn (Person $person) => $this->csvDate($person->birthday)],
                'age' => ['label' => 'Age', 'value' => fn (Person $person) => $person->age],
                'maiden_name' => ['label' => 'Maiden Name', 'value' => fn (Person $person) => $person->maiden_name],
                'spouse_name' => ['label' => 'Spouse Name', 'value' => fn (Person $person) => $person->spouse_name_unlisted],
            ],
            'Profiles' => [
                'profiles' => ['label' => 'Profiles', 'value' => fn (Person $person) => collect($person->profileSummaries($user))->map(fn (array $summary) => trim($summary['label'].(! empty($summary['detail']) ? ': '.$summary['detail'] : '')))->join(', ')],
                'ministry_role' => ['label' => 'Ministry Role', 'value' => fn (Person $person) => $person->ministry_role_label],
                'stage' => ['label' => 'Stage', 'value' => fn (Person $person) => $person->recruitingStageLabel()],
                'engagement_stage' => ['label' => 'Engagement Stage Code', 'value' => fn (Person $person) => $person->recruitingProfile?->engagement_stage],
                'profile_selection' => ['label' => 'Profile Selection', 'value' => fn (Person $person) => $person->effectiveProfileStatus() === 'prospect' ? 'Prospect' : Person::studentStatusLabel($person->effectiveProfileStatus(), '')],
                'recruiter' => ['label' => 'Recruiter', 'value' => fn (Person $person) => $person->recruitingProfile?->recruiter?->name],
                'recruiter_id' => ['label' => 'Recruiter ID', 'value' => fn (Person $person) => $person->recruitingProfile?->recruiter_id],
                'recruited_church' => ['label' => 'Recruited Church', 'value' => fn (Person $person) => $person->recruitingProfile?->recruitedChurch?->display_name],
                'recruited_church_id' => ['label' => 'Recruited Church ID', 'value' => fn (Person $person) => $person->recruitingProfile?->recruited_church_id],
                'hs_grad_year' => ['label' => 'HS Grad', 'value' => fn (Person $person) => $person->effectiveHsGradYear()],
                'pbc_grad_year' => ['label' => 'PBC Grad', 'value' => fn (Person $person) => $person->effectivePbcGradYear()],
                'student_status' => ['label' => 'Student Status', 'value' => fn (Person $person) => Person::studentStatusLabel($person->effectiveStudentStatus(), '')],
                'major_studied' => ['label' => 'Major Studied', 'value' => fn (Person $person) => $person->effectiveMajorStudied()],
                'completion_status' => ['label' => 'Completion Status', 'value' => fn (Person $person) => $this->csvTitle($person->effectiveCompletionStatus())],
                'origin' => ['label' => 'Origin', 'value' => fn (Person $person) => $this->csvTitle($person->effectiveOrigin())],
                'majors' => ['label' => 'Majors', 'value' => fn (Person $person) => collect($person->effectiveMajorsOfInterest())->join(', ')],
            ],
            'Contact' => [
                'email' => ['label' => 'Email', 'value' => fn (Person $person) => $person->email],
                'phone' => ['label' => 'Personal Phone', 'value' => fn (Person $person) => $person->formatted_phone],
                'mobile_phone' => ['label' => 'Mobile Phone', 'value' => fn (Person $person) => PersonPhone::format($person->getAttribute('mobile_phone'))],
                'home_phone' => ['label' => 'Home Phone', 'value' => fn (Person $person) => PersonPhone::format($person->getAttribute('home_phone'))],
                'mailing_list' => ['label' => 'Mailing List', 'value' => fn (Person $person) => $this->csvYesNo($person->mailing_list)],
                'unsubscribe_flags' => ['label' => 'Unsubscribe Flags', 'value' => fn (Person $person) => collect($person->unsubscribe ?? [])->map(fn (mixed $value, mixed $key) => is_string($key) ? ($value ? $this->csvTitle($key) : null) : $this->csvTitle((string) $value))->filter()->join(', ')],
            ],
            'Church' => [
                'home_church' => ['label' => 'Church (City, State)', 'value' => fn (Person $person) => $person->homeChurch?->display_name],
                'church_name' => ['label' => 'Church Name', 'value' => fn (Person $person) => $person->homeChurch?->name],
                'church_phone' => ['label' => 'Church Phone', 'value' => fn (Person $person) => $person->homeChurch?->formatted_phone],
                'church_email' => ['label' => 'Church Email', 'value' => fn (Person $person) => $person->homeChurch?->email],
                'church_address' => ['label' => 'Church Address', 'value' => fn (Person $person) => $this->csvAddress($person->homeChurch?->address_street, $person->homeChurch?->address_city, $person->homeChurch?->address_state, $person->homeChurch?->address_zip)],
                'church_street' => ['label' => 'Church Street', 'value' => fn (Person $person) => $person->homeChurch?->address_street],
                'church_city' => ['label' => 'Church City', 'value' => fn (Person $person) => $person->homeChurch?->address_city],
                'church_state' => ['label' => 'Church State', 'value' => fn (Person $person) => $person->homeChurch?->address_state],
                'church_zip' => ['label' => 'Church Zip', 'value' => fn (Person $person) => $person->homeChurch?->address_zip],
            ],
            'Personal Address' => [
                'personal_address' => ['label' => 'Personal Address', 'value' => fn (Person $person) => $this->csvAddress($person->address_street, $person->address_city, $person->address_state, $person->address_zip)],
                'personal_street' => ['label' => 'Personal Street', 'value' => fn (Person $person) => $person->address_street],
                'personal_city' => ['label' => 'Personal City', 'value' => fn (Person $person) => $person->address_city],
                'personal_state' => ['label' => 'Personal State', 'value' => fn (Person $person) => $person->address_state],
                'personal_zip' => ['label' => 'Personal Zip', 'value' => fn (Person $person) => $person->address_zip],
            ],
            'Activity and Source' => [
                'tags' => ['label' => 'Tags', 'value' => fn (Person $person) => $person->tags->pluck('name')->join(', ')],
                'last_contacted_at' => ['label' => 'Last Contacted', 'value' => fn (Person $person) => $this->csvDate($person->last_contacted_at)],
                'last_engagement_at' => ['label' => 'Last Engagement', 'value' => fn (Person $person) => $this->csvDate($person->last_engagement_at)],
                'pipedrive_id' => ['label' => 'Pipedrive ID', 'value' => fn (Person $person) => $this->externalSourceId($person, 'pipedrive')],
                'pipedrive_last_synced_at' => ['label' => 'Pipedrive Last Synced', 'value' => fn (Person $person) => $this->externalSourceLastSynced($person, 'pipedrive')],
                'created_at' => ['label' => 'Created', 'value' => fn (Person $person) => $this->csvDate($person->created_at)],
                'updated_at' => ['label' => 'Updated', 'value' => fn (Person $person) => $this->csvDate($person->updated_at)],
            ],
        ];

        if (! $user->canAccessSegment(SegmentScope::MINISTRY)) {
            unset($columns['Profiles']['ministry_role']);
        }

        if (! $user->canAccessSegment(SegmentScope::RECRUITING)) {
            unset(
                $columns['Profiles']['stage'],
                $columns['Profiles']['engagement_stage'],
                $columns['Profiles']['recruiter'],
                $columns['Profiles']['recruiter_id'],
                $columns['Profiles']['recruited_church'],
                $columns['Profiles']['recruited_church_id'],
                $columns['Profiles']['hs_grad_year'],
                $columns['Profiles']['origin'],
                $columns['Profiles']['majors'],
            );
        }

        if (! $user->canAccessSegment(SegmentScope::ACADEMIC)) {
            unset(
                $columns['Profiles']['pbc_grad_year'],
                $columns['Profiles']['student_status'],
                $columns['Profiles']['major_studied'],
                $columns['Profiles']['completion_status'],
            );
        }

        return $columns;
    }

    protected function peopleSortableColumns(User $user): array
    {
        return collect([
            'name' => fn (Builder $query, string $direction) => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction),
            'gender' => 'gender',
            'age' => fn (Builder $query, string $direction) => $query
                ->orderByRaw('case when birthday is null then 1 else 0 end')
                ->orderBy('birthday', $direction === 'asc' ? 'desc' : 'asc'),
            'ministry_role' => $user->canAccessSegment(SegmentScope::MINISTRY) ? fn (Builder $query, string $direction) => $query
                ->leftJoin('ministry_profiles as sort_ministry_profiles', 'sort_ministry_profiles.person_id', '=', 'people.id')
                ->leftJoin('church_affiliations as sort_church_affiliations', function ($join) {
                    $join->on('sort_church_affiliations.person_id', '=', 'people.id')
                        ->where('sort_church_affiliations.is_current', true)
                        ->where('sort_church_affiliations.is_primary', true);
                })
                ->select('people.*')
                ->orderByRaw('COALESCE(sort_ministry_profiles.primary_role, sort_church_affiliations.role) '.$direction) : null,
            'home_church' => fn (Builder $query, string $direction) => $query
                ->leftJoin('churches as sort_home_churches', 'sort_home_churches.id', '=', 'people.home_church_id')
                ->select('people.*')
                ->orderBy('sort_home_churches.name', $direction),
            'email' => 'email',
            'phone' => 'phone',
            'hs_grad_year' => $user->canAccessSegment(SegmentScope::RECRUITING) ? fn (Builder $query, string $direction) => $query
                ->leftJoin('recruiting_profiles as sort_recruiting_profiles', 'sort_recruiting_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_recruiting_profiles.hs_grad_year', $direction) : null,
            'pbc_grad_year' => $user->canAccessSegment(SegmentScope::ACADEMIC) ? fn (Builder $query, string $direction) => $query
                ->leftJoin('academic_profiles as sort_academic_profiles', 'sort_academic_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_academic_profiles.pbc_grad_year', $direction) : null,
            'origin' => $user->canAccessSegment(SegmentScope::RECRUITING) ? fn (Builder $query, string $direction) => $query
                ->leftJoin('recruiting_profiles as sort_recruiting_profiles', 'sort_recruiting_profiles.person_id', '=', 'people.id')
                ->select('people.*')
                ->orderBy('sort_recruiting_profiles.origin', $direction) : null,
            'updated_at' => 'updated_at',
            'created_at' => 'created_at',
        ])->filter()->all();
    }

    protected function peopleSystemViews(User $user): array
    {
        return collect([
            ['name' => 'All people', 'url' => route('people.index')],
            $user->canAccessSegment(SegmentScope::RECRUITING) ? ['name' => 'Recruiting', 'url' => route('people.index', ['profiles' => ['recruiting']])] : null,
            ['name' => 'Missing email', 'url' => route('people.index', ['has_email' => 'no'])],
            ['name' => 'Missing phone', 'url' => route('people.index', ['has_phone' => 'no'])],
        ])->filter()->values()->all();
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()?->canAccessAnySegment(SegmentScope::keys()), 403);

        return view('people.create', $this->createData($request));
    }

    public function drawerCreate(Request $request): View
    {
        abort_unless($request->user()?->canAccessAnySegment(SegmentScope::keys()), 403);

        return view('people._drawer-create', $this->createData($request));
    }

    protected function createData(?Request $request = null): array
    {
        $profileContext = $this->resolveCreateProfileContext($request?->query('profile', $request?->input('profile_context')), $request?->user());

        return [
            'person' => new Person,
            'profileContext' => $profileContext,
            'createTitle' => $this->createTitle($profileContext),
            'createEyebrow' => $this->createEyebrow($profileContext),
            'genders' => Person::GENDERS,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'interestLevels' => Person::INTEREST_LEVELS,
            'recruiterOptions' => $this->recruiterOptions(),
        ];
    }

    protected function resolveCreateProfileContext(mixed $profile, ?User $user): ?string
    {
        $profile = is_string($profile) ? $profile : null;

        return match ($profile) {
            'academic' => $user?->canAccessSegment(SegmentScope::ACADEMIC) ? 'academic' : null,
            'ministry' => $user?->canAccessSegment(SegmentScope::MINISTRY) ? 'ministry' : null,
            'guest_speaker' => $user?->canAccessSegment(SegmentScope::GUEST_SPEAKERS) ? 'guest_speaker' : null,
            default => null,
        };
    }

    protected function createTitle(?string $profileContext): string
    {
        return match ($profileContext) {
            'academic' => 'New Student',
            'ministry' => 'New Ministry Leader',
            'guest_speaker' => 'New Guest Speaker',
            default => 'New Person',
        };
    }

    protected function createEyebrow(?string $profileContext): string
    {
        return match ($profileContext) {
            'academic' => 'Academic',
            'ministry' => 'Ministry',
            'guest_speaker' => 'Guest Speaker',
            default => 'New Person',
        };
    }

    public function store(Request $request): RedirectResponse|Response
    {
        abort_unless($request->user()?->canAccessAnySegment(SegmentScope::keys()), 403);

        try {
            $attributes = $this->validatedData($request);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('people._drawer-create', array_merge($this->createData($request), [
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ])), 422);
            }

            throw $exception;
        }

        $profileAttributes = $this->profileAttributesForUser($attributes, null, $request->user());

        $person = Person::create($this->personAttributes($attributes));
        $person->syncProfileData($profileAttributes);

        if (($attributes['profile_context'] ?? null) === 'guest_speaker') {
            $person->guestSpeakerProfile()->updateOrCreate([], Arr::only($attributes, ['shirt_size', 'snack_preferences', 'bio', 'headshot_path']));
        }

        $person->syncFoundationFromLegacy();
        $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
        $person->syncRecruitedChurchFromChurchForRecruitingOnly();
        $person->syncRoles($person->derivedRoles());
        app(PersonHistoryRecorder::class)->record(
            $person,
            'person_created',
            $person->full_name.' was created.',
            user: $request->user(),
        );

        if ($this->isHtmx($request)) {
            return response()->view('people._drawer', $this->personDrawerData($person->fresh()));
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Person created successfully.');
    }

    public function show(Request $request, Person $person): View
    {
        $this->authorizePersonAccess($request, $person);

        return view('people.show', $this->personProfileData($person));
    }

    public function profileFieldEdit(Request $request, Person $person, string $field): View
    {
        abort_unless(in_array($field, $this->profileQuickEditFields(), true), 404);
        $this->authorizeProfileFieldAccess($request, $person, $field);

        return view('people.profile._field', $this->profileFieldData($this->loadPersonForProfile($person), $field, true));
    }

    public function profileChurchModalEdit(Request $request, Person $person): View
    {
        $this->authorizePersonAccess($request, $person);

        return view('people.profile._church-change-modal', [
            'person' => $person->load('homeChurch'),
            'formAction' => route('people.profile.fields.update', [$person, 'church']),
            'refreshTarget' => 'person-profile-field-church',
            'refreshView' => 'people.profile._field',
            'refreshData' => $this->profileFieldData($this->loadPersonForProfile($person), 'church'),
        ]);
    }

    public function profileFieldUpdate(Request $request, Person $person, string $field): Response
    {
        abort_unless(in_array($field, $this->profileQuickEditFields(), true), 404);
        $this->authorizeProfileFieldAccess($request, $person, $field);

        try {
            $attributes = $this->validatedProfileFieldData($request, $person, $field);
        } catch (ValidationException $exception) {
            $request->flash();

            if ($field === 'church' && $this->isHtmx($request)) {
                return response(view('people.profile._church-change-modal', [
                    'person' => $person->load('homeChurch'),
                    'formAction' => route('people.profile.fields.update', [$person, 'church']),
                    'refreshTarget' => 'person-profile-field-church',
                    'refreshView' => 'people.profile._field',
                    'refreshData' => $this->profileFieldData($this->loadPersonForProfile($person), 'church'),
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ]), 422);
            }

            return response(view('people.profile._field', array_merge($this->profileFieldData($this->loadPersonForProfile($person), $field, true), [
                'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
            ])), 422);
        }

        if ($field === 'profile_selection' && ! $this->canSetProfileSelection($request->user(), $person, $attributes['profile_selection'])) {
            abort(403);
        }

        $this->applyProfileFieldUpdate($request, $person, $field, $attributes);

        if ($field === 'church' && $this->isHtmx($request)) {
            return response()->view('people.profile._modal-field-update-response', [
                'targetId' => 'person-profile-field-church',
                'view' => 'people.profile._field',
                'data' => $this->profileFieldData($this->loadPersonForProfile($person->fresh()), $field),
            ]);
        }

        return response()->view('people.profile._field', $this->profileFieldData($this->loadPersonForProfile($person->fresh()), $field));
    }

    public function profileProfileModalCreate(Request $request, Person $person, string $profile): View
    {
        abort_unless(in_array($profile, ['recruiting', 'academic', 'ministry', 'guest_speaker'], true), 404);
        $this->authorizePersonProfileAccess($request, $person, $this->profileScope($profile));

        return view('people.profile._profile-create-modal', [
            'person' => $this->loadPersonForProfile($person),
            'profile' => $profile,
            'recruiterOptions' => $this->recruiterOptions(),
        ]);
    }

    public function profileProfileStore(Request $request, Person $person, string $profile): RedirectResponse|Response
    {
        abort_unless(in_array($profile, ['recruiting', 'academic', 'ministry', 'guest_speaker'], true), 404);
        $this->authorizePersonProfileAccess($request, $person, $this->profileScope($profile));

        try {
            $validated = $this->validatedProfileCreationData($request, $profile);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('people.profile._profile-create-modal', [
                    'person' => $this->loadPersonForProfile($person),
                    'profile' => $profile,
                    'recruiterOptions' => $this->recruiterOptions(),
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ]), 422);
            }

            throw $exception;
        }

        match ($profile) {
            'recruiting' => $person->recruitingProfile()->updateOrCreate([], [
                'engagement_stage' => $validated['engagement_stage'] ?? Person::DEFAULT_RECRUITING_ENGAGEMENT_STAGE,
                'recruiter_id' => $validated['recruiter_id'] ?? null,
                'hs_grad_year' => $validated['hs_grad_year'] ?? null,
                'origin' => $validated['origin'] ?? null,
                'majors_of_interest' => $validated['majors_of_interest'] ?? null,
            ]),
            'academic' => $person->academicProfile()->updateOrCreate([], [
                'student_status' => $validated['student_status'],
                'pbc_grad_year' => $validated['pbc_grad_year'] ?? null,
                'major_studied' => $validated['major_studied'] ?? null,
                'completion_status' => $validated['completion_status'] ?? null,
                'inactive_at' => null,
                'inactive_reason' => null,
            ]),
            'ministry' => $person->ministryProfile()->updateOrCreate([], [
                'primary_role' => $validated['ministry_role'],
            ]),
            'guest_speaker' => $person->guestSpeakerProfile()->updateOrCreate([], Arr::only($validated, ['shirt_size', 'snack_preferences', 'bio', 'headshot_path'])),
        };

        if ($profile === 'ministry' && array_key_exists('home_church_id', $validated)) {
            $originalChurchId = $person->home_church_id;
            $originalRole = $person->effectiveMinistryRole() ?: 'member';

            DB::transaction(function () use ($person, $validated, $originalChurchId, $originalRole): void {
                if ((int) ($originalChurchId ?? 0) !== (int) ($validated['home_church_id'] ?? 0)) {
                    app(SeniorPastorAssignmentService::class)->clearForPerson($person);
                }

                $person->update(Arr::only($validated, ['home_church_id']));
                $person->syncCurrentChurchAffiliation(
                    $validated['affiliation_change_mode'] ?? null,
                    $this->affiliationDateAttributes($validated),
                    $originalChurchId,
                    $originalRole,
                    $validated['ministry_role'] ?: 'member',
                );
            });
        }

        $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
        $person->syncRoles($person->derivedRoles());

        app(PersonHistoryRecorder::class)->record(
            $person,
            $profile.'_profile_created',
            $person->full_name.' '.str($profile)->replace('_', ' ')->title().' profile was created.',
            subject: match ($profile) {
                'recruiting' => $person->recruitingProfile,
                'academic' => $person->academicProfile,
                'ministry' => $person->ministryProfile,
                'guest_speaker' => $person->guestSpeakerProfile,
            },
            user: $request->user(),
        );

        if ($this->isHtmx($request)) {
            return response()->view('people.profile._profile-create-response', $this->personProfileData($person->fresh()));
        }

        return redirect()->route('people.show', $person)
            ->with('status', str($profile)->replace('_', ' ')->title().' profile created.');
    }

    public function profileRecruitingReactivateModal(Request $request, Person $person): View
    {
        $this->authorizePersonProfileAccess($request, $person, SegmentScope::RECRUITING);
        $person = $this->loadPersonForProfile($person);
        abort_unless($person->recruitingProfile?->inactive_at, 404);

        return view('people.profile._profile-reactivate-modal', [
            'person' => $person,
        ]);
    }

    public function profileRecruitingReactivate(Request $request, Person $person): RedirectResponse|Response
    {
        $this->authorizePersonProfileAccess($request, $person, SegmentScope::RECRUITING);

        try {
            $validated = $request->validate([
                'engagement_stage' => ['required', Rule::in(array_values(Person::RECRUITING_ENGAGEMENT_STAGES))],
            ]);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('people.profile._profile-reactivate-modal', [
                    'person' => $this->loadPersonForProfile($person),
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ]), 422);
            }

            throw $exception;
        }

        $profile = $person->recruitingProfile()->inactive()->first();
        abort_unless($profile, 404);

        $previousStage = $profile->engagement_stage;
        $previousReason = $profile->inactive_reason;

        $profile->update([
            'engagement_stage' => $validated['engagement_stage'],
            'inactive_at' => null,
            'inactive_reason' => null,
        ]);

        $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
        $person->syncRoles($person->derivedRoles());
        app(PersonHistoryRecorder::class)->record(
            $person,
            'recruiting_profile_reactivated',
            $person->full_name.' recruiting profile was reactivated at '.($person->recruitingStageLabel() ?: 'No Stage').'.',
            'engagement_stage',
            $previousStage,
            $validated['engagement_stage'],
            $person->recruitingProfile,
            $request->user(),
            metadata: ['inactive_reason' => $previousReason],
        );

        if ($this->isHtmx($request)) {
            return response()->view('people.profile._profile-create-response', $this->personProfileData($person->fresh()));
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Recruiting profile reactivated.');
    }

    public function drawer(Request $request, Person $person): View
    {
        $this->authorizePersonAccess($request, $person);

        $drawerSnapshot = $request->query('snapshot');

        return view('people._drawer', $this->personDrawerData($person, is_string($drawerSnapshot) ? $drawerSnapshot : null));
    }

    public function drawerEdit(Request $request, Person $person): View
    {
        $this->authorizePersonAccess($request, $person);

        return view('people._drawer-edit', $this->drawerEditData($person));
    }

    public function drawerChurchModalEdit(Request $request, Person $person): View
    {
        $this->authorizePersonAccess($request, $person);

        return view('people.profile._church-change-modal', [
            'person' => $person->load('homeChurch'),
            'formAction' => route('people.drawer.fields.update', [$person, 'church']),
            'refreshTarget' => 'person-field-church',
            'refreshView' => 'people._drawer-church-card',
            'refreshData' => [
                'person' => $person->load('homeChurch'),
            ],
        ]);
    }

    public function drawerFieldEdit(Request $request, Person $person, string $field): View
    {
        abort_unless(in_array($field, $this->drawerQuickEditFields(), true), 404);
        $this->authorizeProfileFieldAccess($request, $person, $field);

        if ($field === 'recruiting_tags') {
            abort_unless($person->hasActiveRecruitingProfile(), 404);

            return view('people._drawer-recruiting-tags-card', $this->drawerFieldData($this->loadPersonForDrawer($person), $field, true));
        }

        if (in_array($field, $this->drawerRecruitingQuickEditFields(), true)) {
            abort_unless($person->hasActiveRecruitingProfile(), 404);

            return view('people._drawer-recruiting-field', $this->drawerFieldData($this->loadPersonForDrawer($person), $field, true));
        }

        if ($field === 'tags') {
            return view('people._drawer-tags-card', $this->drawerFieldData($this->loadPersonForDrawer($person), $field, true));
        }

        if ($field === 'church') {
            return $this->drawerChurchModalEdit($person);
        }

        return view('people._drawer-field', $this->drawerFieldData($person, $field, true));
    }

    public function drawerFieldUpdate(Request $request, Person $person, string $field): Response
    {
        abort_unless(in_array($field, $this->drawerQuickEditFields(), true), 404);
        $this->authorizeProfileFieldAccess($request, $person, $field);

        if (in_array($field, $this->drawerRecruitingQuickEditFields(), true)) {
            abort_unless($person->hasActiveRecruitingProfile(), 404);
        }

        try {
            $attributes = $this->validatedDrawerFieldData($request, $person, $field);
        } catch (ValidationException $exception) {
            $request->flash();
            $errors = (new ViewErrorBag)->put('default', $exception->validator->errors());

            if ($field === 'recruiting_tags') {
                return response(view('people._drawer-recruiting-tags-card', array_merge($this->drawerFieldData($this->loadPersonForDrawer($person), $field, true), [
                    'errors' => $errors,
                ])), 422);
            }

            if (in_array($field, $this->drawerRecruitingQuickEditFields(), true)) {
                return response(view('people._drawer-recruiting-field', array_merge($this->drawerFieldData($this->loadPersonForDrawer($person), $field, true), [
                    'errors' => $errors,
                ])), 422);
            }

            if ($field === 'tags') {
                return response(view('people._drawer-tags-card', array_merge($this->drawerFieldData($this->loadPersonForDrawer($person), $field, true), [
                    'errors' => $errors,
                ])), 422);
            }

            if ($field === 'church') {
                return response(view('people.profile._church-change-modal', [
                    'person' => $person->load('homeChurch'),
                    'formAction' => route('people.drawer.fields.update', [$person, 'church']),
                    'refreshTarget' => 'person-field-church',
                    'refreshView' => 'people._drawer-church-card',
                    'refreshData' => [
                        'person' => $person->load('homeChurch'),
                    ],
                    'errors' => $errors,
                ]), 422);
            }

            return response(view('people._drawer-field', array_merge($this->drawerFieldData($person, $field, true), [
                'errors' => $errors,
            ])), 422);
        }

        if ($field === 'recruiting_tags') {
            $profile = $person->recruitingProfile()->firstOrFail();
            $beforeTagNames = $profile->tags()->orderBy('name')->pluck('name')->all();
            $syncPayload = collect($attributes['tag_ids'] ?? [])
                ->mapWithKeys(fn (int $id) => [$id => ['source' => 'manual']])
                ->all();

            $profile->tags()->sync($syncPayload);
            $afterTagNames = $profile->tags()->orderBy('name')->pluck('name')->all();
            app(PersonHistoryRecorder::class)->recordIfChanged(
                $person,
                'tags_updated',
                'recruiting_tags',
                $beforeTagNames,
                $afterTagNames,
                'Recruiting Tags',
                $profile,
                $request->user(),
            );

            return response()->view('people._drawer-recruiting-tags-card', $this->drawerFieldData($this->loadPersonForDrawer($person), $field));
        }

        if (in_array($field, $this->drawerRecruitingQuickEditFields(), true)) {
            $profile = $person->recruitingProfile()->first();
            $before = collect($attributes)
                ->mapWithKeys(fn (mixed $value, string $key) => [$key => $profile?->getAttribute($key)])
                ->all();

            $person->recruitingProfile()->update($attributes);

            $person->refresh()->load(['recruitingProfile.recruiter']);
            $this->recordAttributeChanges(
                $person,
                'recruiting_profile_updated',
                $before,
                collect(array_keys($attributes))->mapWithKeys(fn (string $key) => [$key => $person->recruitingProfile?->getAttribute($key)])->all(),
                $request,
                $person->recruitingProfile,
            );

            return response()->view('people._drawer-recruiting-field', $this->drawerFieldData($this->loadPersonForDrawer($person), $field));
        }

        if ($field === 'tags') {
            $beforeTagNames = $person->tags()->orderBy('name')->pluck('name')->all();
            $syncPayload = collect($attributes['tag_ids'] ?? [])
                ->mapWithKeys(fn (int $id) => [$id => ['source' => 'manual']])
                ->all();

            $person->tags()->sync($syncPayload);
            $afterTagNames = $person->tags()->orderBy('name')->pluck('name')->all();
            app(PersonHistoryRecorder::class)->recordIfChanged(
                $person,
                'tags_updated',
                'tags',
                $beforeTagNames,
                $afterTagNames,
                'Tags',
                user: $request->user(),
            );

            return response()->view('people._drawer-tags-card', $this->drawerFieldData($this->loadPersonForDrawer($person), $field));
        }

        if ($field === 'church') {
            $originalChurchId = (string) ($person->home_church_id ?? '');
            $originalChurchIdForHistory = $person->home_church_id;
            $originalRoleForHistory = $person->effectiveMinistryRole() ?: 'member';
            $originalChurchName = $person->homeChurch?->display_name;

            DB::transaction(function () use ($person, $attributes, $originalChurchIdForHistory, $originalRoleForHistory): void {
                if ((int) ($originalChurchIdForHistory ?? 0) !== (int) ($attributes['home_church_id'] ?? 0)) {
                    app(SeniorPastorAssignmentService::class)->clearForPerson($person);
                }

                $person->update(Arr::only($attributes, ['home_church_id']));
                $person->syncCurrentChurchAffiliation(
                    $attributes['affiliation_change_mode'] ?? null,
                    $this->affiliationDateAttributes($attributes),
                    $originalChurchIdForHistory,
                    $originalRoleForHistory,
                    null,
                );
                $person->syncSpouseRelationshipFromLegacy();
            });
            $person->refresh()->load(['homeChurch', 'personRoles', 'recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);

            if ($originalChurchId !== (string) ($person->home_church_id ?? '')) {
                $person->syncRecruitedChurchFromChurchForRecruitingOnly();
                app(PersonHistoryRecorder::class)->record(
                    $person,
                    ($attributes['affiliation_change_mode'] ?? null) === 'history' ? 'church_affiliation_changed' : 'church_affiliation_corrected',
                    collect([
                        $person->full_name,
                        ($attributes['affiliation_change_mode'] ?? null) === 'history' ? 'changed churches from' : 'church was corrected from',
                        $originalChurchName ?: 'none',
                        'to',
                        $person->homeChurch?->display_name ?: 'none',
                    ])->join(' ').'.',
                    'home_church_id',
                    $originalChurchIdForHistory,
                    $person->home_church_id,
                    $person->currentPrimaryAffiliation(),
                    $request->user(),
                );
            }

            $person->syncRoles($person->derivedRoles());

            if ($this->isHtmx($request)) {
                return response()->view('people.profile._modal-field-update-response', [
                    'targetId' => 'person-field-church',
                    'view' => 'people._drawer-church-card',
                    'data' => [
                        'person' => $person->refresh()->load('homeChurch'),
                    ],
                ]);
            }

            return response()->view('people._drawer-church-card', [
                'person' => $person->refresh()->load('homeChurch'),
            ]);
        }

        $person->update($attributes);

        return response()->view('people._drawer-field', $this->drawerFieldData($person->fresh(), $field));
    }

    public function drawerRecruitingDeactivate(Request $request, Person $person): RedirectResponse|Response
    {
        $this->authorizePersonProfileAccess($request, $person, SegmentScope::RECRUITING);
        abort_unless($person->hasActiveRecruitingProfile(), 404);

        $validated = $request->validate([
            'inactive_reason' => ['required', Rule::in(array_keys(RecruitingProfile::INACTIVE_REASONS))],
        ]);

        $shouldDeleteProfile = $validated['inactive_reason'] === RecruitingProfile::DELETE_PROFILE_REASON;

        if ($shouldDeleteProfile) {
            $person->recruitingProfile()
                ->active()
                ->delete();
        } else {
            $person->recruitingProfile()
                ->active()
                ->update([
                    'inactive_at' => now(),
                    'inactive_reason' => $validated['inactive_reason'],
                ]);
        }

        $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
        $person->syncRoles($person->derivedRoles());
        app(PersonHistoryRecorder::class)->record(
            $person,
            $shouldDeleteProfile ? 'recruiting_profile_deleted' : 'recruiting_profile_deactivated',
            $shouldDeleteProfile
                ? $person->full_name.' recruiting profile was deleted.'
                : $person->full_name.' recruiting profile was deactivated: '.(RecruitingProfile::INACTIVE_REASONS[$validated['inactive_reason']] ?? $validated['inactive_reason']).'.',
            $shouldDeleteProfile ? null : 'inactive_reason',
            $shouldDeleteProfile ? null : null,
            $shouldDeleteProfile ? null : $validated['inactive_reason'],
            $shouldDeleteProfile ? null : $person->recruitingProfile,
            $request->user(),
        );

        if ($this->isHtmx($request)) {
            return response()->view('people._drawer', $this->personDrawerData($person, 'recruiting'));
        }

        return redirect()->route('people.show', $person)
            ->with('status', $shouldDeleteProfile ? 'Recruiting profile deleted.' : 'Recruit deactivated.');
    }

    public function drawerRecruitingAcceptApplication(Request $request, Person $person): RedirectResponse|Response
    {
        $this->authorizePersonProfileAccess($request, $person, SegmentScope::RECRUITING);
        abort_unless($person->hasActiveRecruitingProfile(), 404);

        DB::transaction(function () use ($person): void {
            $person->academicProfile()->updateOrCreate([], [
                'student_status' => 'application_submitted',
                'inactive_at' => null,
                'inactive_reason' => null,
            ]);

            $person->recruitingProfile()
                ->active()
                ->update([
                    'inactive_at' => now(),
                    'inactive_reason' => 'converted_to_academic',
                ]);
        });

        $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
        $person->syncRoles($person->derivedRoles());
        app(PersonHistoryRecorder::class)->record(
            $person,
            'recruiting_converted_to_academic',
            $person->full_name.' was converted from recruiting to academic onboarding.',
            subject: $person->academicProfile,
            user: $request->user(),
        );

        if ($this->isHtmx($request)) {
            return response()->view('people._drawer', $this->personDrawerData($person, 'academic'));
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Application accepted.');
    }

    public function drawerAcademicDeactivate(Request $request, Person $person): RedirectResponse|Response
    {
        $this->authorizePersonProfileAccess($request, $person, SegmentScope::ACADEMIC);
        $person->loadMissing('academicProfile');
        abort_unless($person->hasActiveAcademicProfile(), 404);

        $validated = $request->validate([
            'inactive_reason' => ['required', Rule::in(array_keys(AcademicProfile::INACTIVE_REASONS))],
            'note' => ['nullable', 'string'],
        ]);

        $profile = $person->academicProfile()->active()->first();
        abort_unless($profile, 404);

        $noteBody = trim((string) ($validated['note'] ?? ''));
        $reasonLabel = AcademicProfile::INACTIVE_REASONS[$validated['inactive_reason']] ?? $validated['inactive_reason'];

        DB::transaction(function () use ($person, $profile, $validated, $noteBody, $request): void {
            $profile->update([
                'inactive_at' => now(),
                'inactive_reason' => $validated['inactive_reason'],
            ]);

            if ($noteBody !== '') {
                $note = $person->notes()->create([
                    'body' => $noteBody,
                    'format' => 'markdown',
                    'created_by' => $request->user()?->id,
                    'updated_by' => $request->user()?->id,
                ]);

                app(PersonActivityProjection::class)->touchForNote($note);
            }
        });

        $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
        $person->syncRoles($person->derivedRoles());
        app(PersonHistoryRecorder::class)->record(
            $person,
            'academic_profile_deactivated',
            $person->full_name.' academic profile was deactivated: '.$reasonLabel.'.',
            'inactive_reason',
            null,
            $validated['inactive_reason'],
            $person->academicProfile,
            $request->user(),
            metadata: ['note_added' => $noteBody !== ''],
        );

        if ($this->isHtmx($request)) {
            return response()->view('people._drawer', $this->personDrawerData($person, 'academic'));
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Academic profile deactivated.');
    }

    public function edit(Request $request, Person $person): View
    {
        $this->authorizePersonEdit($request, $person);

        return view('people.edit', [
            'person' => $person->load(['personRoles', 'recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations', 'tags']),
            'genders' => Person::GENDERS,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'interestLevels' => Person::INTEREST_LEVELS,
            'recruiterOptions' => $this->recruiterOptions(),
        ]);
    }

    public function update(Request $request, Person $person): RedirectResponse|Response
    {
        $this->authorizePersonEdit($request, $person);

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

        $originalChurchId = $person->home_church_id;
        $originalRole = $person->effectiveMinistryRole() ?: 'member';
        $hadRecruitingProfile = $person->recruitingProfile()->exists();
        $beforeHistory = $this->historySnapshot($person->loadMissing(['recruitingProfile', 'academicProfile', 'ministryProfile']));

        $profileAttributes = $this->profileAttributesForUser($attributes, $person, $request->user());

        DB::transaction(function () use ($person, $attributes, $profileAttributes, $originalChurchId, $originalRole): void {
            if ((int) ($originalChurchId ?? 0) !== (int) ($attributes['home_church_id'] ?? 0)) {
                app(SeniorPastorAssignmentService::class)->clearForPerson($person);
            }

            $person->update($this->personAttributes($attributes));
            $person->syncProfileData($profileAttributes, false);
            $person->syncCurrentChurchAffiliation(
                $attributes['affiliation_change_mode'] ?? null,
                $this->affiliationDateAttributes($attributes),
                $originalChurchId,
                $originalRole,
                array_key_exists('ministry_role', $profileAttributes) ? ($profileAttributes['ministry_role'] ?: 'member') : null,
            );
            $person->syncSpouseRelationshipFromLegacy();
        });
        $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);

        if ((string) ($originalChurchId ?? '') !== (string) ($person->home_church_id ?? '') || (! $hadRecruitingProfile && $person->recruitingProfile)) {
            $person->syncRecruitedChurchFromChurchForRecruitingOnly();
        }

        $person->syncRoles($person->derivedRoles());
        $this->recordAttributeChanges($person, 'person_profile_updated', $beforeHistory, $this->historySnapshot($person), $request);

        if ($this->isHtmx($request)) {
            return response()->view('people._drawer', $this->personDrawerData($person->fresh()));
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Person updated successfully.');
    }

    public function destroy(Request $request, Person $person): RedirectResponse
    {
        $this->authorizePersonAccess($request, $person);
        abort_unless($request->user()->can(PermissionCatalog::PEOPLE_DELETE), 403);
        abort_unless(collect(SegmentScope::keys())
            ->filter(fn (string $scope) => $person->hasSegmentScopeProfile($scope))
            ->every(fn (string $scope) => $request->user()->canEditSegment($scope)), 403);

        DB::transaction(function () use ($person): void {
            app(SeniorPastorAssignmentService::class)->clearForPerson($person);
            $person->delete();
        });

        return redirect()->route('people.index')
            ->with('status', 'Person deleted successfully.');
    }

    protected function validatedData(Request $request, ?Person $person = null): array
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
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
            'mobile_phone' => $this->phoneValidationRules($request, 'mobile_phone'),
            'mobile_phone_international' => ['nullable', 'boolean'],
            'home_phone' => $this->phoneValidationRules($request, 'home_phone'),
            'home_phone_international' => ['nullable', 'boolean'],
            'preferred_phone_type' => ['nullable', Rule::in(Person::PHONE_TYPES)],
            'clear_unclassified_phone' => ['nullable', 'boolean'],
            'phones' => ['nullable', 'array', 'max:2'],
            'phones.*' => ['array'],
            'phones.*.number' => $this->phoneEditorNumberValidationRules($request),
            'phones.*.type' => ['nullable', Rule::in(Person::PHONE_TYPES)],
            'phones.*.international' => ['nullable', 'boolean'],
            'preferred_phone_index' => ['nullable', 'integer', Rule::in([0, 1])],
            'phone_editor_submitted' => ['nullable', 'boolean'],
            'home_church_id' => ['nullable', 'exists:churches,id'],
            'gender' => ['nullable', Rule::in(Person::GENDERS)],
            'birthday' => ['nullable', 'date'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            'address_state' => ['nullable', 'string', 'size:2'],
            'address_zip' => ['nullable', 'string', 'max:20'],
            'maiden_name' => ['nullable', 'string', 'max:255'],
            'legal_first_name' => ['nullable', 'string', 'max:255'],
            'spouse_name_unlisted' => ['nullable', 'string', 'max:255'],
            'spouse_id' => ['nullable', 'exists:people,id'],
            'hs_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
            'pbc_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
            'major_studied' => ['nullable', Rule::in(Person::MAJORS_OF_INTEREST)],
            'ministry_role' => ['nullable', Rule::in(array_keys(Person::MINISTRY_ROLE_OPTIONS))],
            'profile_selection' => ['nullable', Rule::in($this->profileSelectionOptions())],
            'completion_status' => ['nullable', Rule::in(Person::COMPLETION_STATUSES)],
            'origin' => ['nullable', Rule::in(Person::ORIGINS)],
            'mailing_list' => ['nullable', 'boolean'],
            'majors_of_interest' => ['nullable', 'array'],
            'majors_of_interest.*' => ['required', Rule::in(Person::MAJORS_OF_INTEREST)],
            'card_photo_url' => ['nullable', 'url', 'max:2048'],
            'submitted_by' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:255'],
            'interest_level' => [
                'nullable',
                Rule::in(Person::INTEREST_LEVELS),
            ],
            'recruiter_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! filled($value)) {
                        return;
                    }

                    if (! $this->activeRecruiterExists($value)) {
                        $fail('The selected recruiter must be an active Recruiting user.');
                    }
                },
            ],
            'affiliation_change_mode' => ['nullable', Rule::in(['correction', 'history'])],
            'affiliation_started_year' => ['nullable', 'integer', 'between:1800,2200'],
            'affiliation_started_month' => ['nullable', 'integer', 'between:1,12'],
            'affiliation_started_day' => ['nullable', 'integer', 'between:1,31'],
            'previous_affiliation_ended_unknown' => ['nullable', 'boolean'],
            'previous_affiliation_ended_year' => ['nullable', 'integer', 'between:1800,2200'],
            'previous_affiliation_ended_month' => ['nullable', 'integer', 'between:1,12'],
            'previous_affiliation_ended_day' => ['nullable', 'integer', 'between:1,31'],
            'profile_context' => ['nullable', Rule::in(['academic', 'ministry', 'guest_speaker'])],
            'shirt_size' => ['nullable', 'string', 'max:50'],
            'snack_preferences' => ['nullable', 'string', 'max:1000'],
            'bio' => ['nullable', 'string'],
            'headshot_path' => ['nullable', 'string', 'max:2048'],
        ]);

        foreach (['mailing_list', 'previous_affiliation_ended_unknown'] as $booleanField) {
            if (array_key_exists($booleanField, $validated)) {
                $validated[$booleanField] = (bool) $validated[$booleanField];
            }
        }

        if (array_key_exists('phone', $validated)) {
            $validated['phone'] = PhoneNumber::normalize($validated['phone'], (bool) ($validated['phone_international'] ?? false));
        }

        unset($validated['phone_international']);
        $validated = $request->boolean('phone_editor_submitted')
            ? $this->normalizePhoneEditorData($validated)
            : $this->normalizeTypedPhoneData($request, $person, $validated);

        $validated['profile_context'] = $this->resolveCreateProfileContext($validated['profile_context'] ?? null, $request->user());

        $validated['profile_selection'] = $this->resolveProfileSelection($validated['profile_selection'] ?? null, $person?->effectiveProfileStatus());

        if (($validated['profile_context'] ?? null) === 'academic') {
            $validated['profile_selection'] = $validated['profile_selection'] !== 'none'
                ? $validated['profile_selection']
                : 'application_submitted';
        }

        if (($validated['profile_context'] ?? null) === 'ministry' && blank($validated['ministry_role'] ?? null)) {
            throw ValidationException::withMessages([
                'ministry_role' => 'The ministry role field is required.',
            ]);
        }

        if ($validated['profile_selection'] === 'recruiting') {
            $validated['interest_level'] = $validated['interest_level'] ?? Person::DEFAULT_INTEREST_LEVEL;
            $validated['completion_status'] = null;
        }

        return $validated;
    }

    protected function validatedDrawerFieldData(Request $request, Person $person, string $field): array
    {
        $rules = match ($field) {
            'email' => ['email' => ['nullable', 'email', 'max:255']],
            'phone' => [
                'mobile_phone' => $this->phoneValidationRules($request, 'mobile_phone'),
                'mobile_phone_international' => ['nullable', 'boolean'],
                'home_phone' => $this->phoneValidationRules($request, 'home_phone'),
                'home_phone_international' => ['nullable', 'boolean'],
                'preferred_phone_type' => ['nullable', Rule::in(Person::PHONE_TYPES)],
                'clear_unclassified_phone' => ['nullable', 'boolean'],
                'phones' => ['nullable', 'array', 'max:2'],
                'phones.*' => ['array'],
                'phones.*.number' => $this->phoneEditorNumberValidationRules($request),
                'phones.*.type' => ['nullable', Rule::in(Person::PHONE_TYPES)],
                'phones.*.international' => ['nullable', 'boolean'],
                'preferred_phone_index' => ['nullable', 'integer', Rule::in([0, 1])],
                'phone_editor_submitted' => ['nullable', 'boolean'],
            ],
            'birthday' => ['birthday' => ['nullable', 'date']],
            'church' => [
                'home_church_id' => ['nullable', 'exists:churches,id'],
                'affiliation_change_mode' => ['nullable', Rule::in(['correction', 'history'])],
                'affiliation_started_year' => ['nullable', 'integer', 'between:1800,2200'],
                'affiliation_started_month' => ['nullable', 'integer', 'between:1,12'],
                'affiliation_started_day' => ['nullable', 'integer', 'between:1,31'],
                'previous_affiliation_ended_unknown' => ['nullable', 'boolean'],
                'previous_affiliation_ended_year' => ['nullable', 'integer', 'between:1800,2200'],
                'previous_affiliation_ended_month' => ['nullable', 'integer', 'between:1,12'],
                'previous_affiliation_ended_day' => ['nullable', 'integer', 'between:1,31'],
            ],
            'tags' => [
                'tag_ids' => ['nullable', 'array'],
                'tag_ids.*' => [
                    'integer',
                    Rule::exists('tags', 'id')->where(function ($query): void {
                        $query->where(function ($query): void {
                            $query->where('type', Tag::SCOPE_PERSON)
                                ->orWhereNull('type')
                                ->orWhere('type', '');
                        });
                    }),
                ],
            ],
            'recruiting_tags' => [
                'tag_ids' => ['nullable', 'array'],
                'tag_ids.*' => [
                    'integer',
                    Rule::exists('tags', 'id')->where(function ($query): void {
                        $query->where('type', Tag::SCOPE_RECRUITING);
                    }),
                ],
            ],
            'recruiting_stage' => ['engagement_stage' => ['required', Rule::in(array_values(Person::RECRUITING_ENGAGEMENT_STAGES))]],
            'recruiter' => [
                'recruiter_id' => [
                    'nullable',
                    'integer',
                    function (string $attribute, mixed $value, \Closure $fail) {
                        if (! filled($value)) {
                            return;
                        }

                        if (! $this->activeRecruiterExists($value)) {
                            $fail('The selected recruiter must be an active Recruiting user.');
                        }
                    },
                ],
            ],
            'hs_grad_year' => ['hs_grad_year' => ['nullable', 'integer', 'between:1900,2100']],
            'origin' => ['origin' => ['nullable', Rule::in(Person::ORIGINS)]],
            'majors_of_interest' => [
                'majors_of_interest' => ['nullable', 'array'],
                'majors_of_interest.*' => ['required', Rule::in(Person::MAJORS_OF_INTEREST)],
            ],
            'address' => [
                'address_street' => ['nullable', 'string', 'max:255'],
                'address_city' => ['nullable', 'string', 'max:255'],
                'address_state' => ['nullable', 'string', 'size:2'],
                'address_zip' => ['nullable', 'string', 'max:20'],
            ],
            default => abort(404),
        };

        $validated = $request->validate($rules);

        if ($field === 'phone') {
            $validated = $request->boolean('phone_editor_submitted')
                ? $this->normalizePhoneEditorData($validated)
                : $this->normalizeTypedPhoneData($request, $person, $validated);
        }

        if ($field === 'address' && array_key_exists('address_state', $validated) && filled($validated['address_state'])) {
            $validated['address_state'] = strtoupper($validated['address_state']);
        }

        if ($field === 'church' && array_key_exists('previous_affiliation_ended_unknown', $validated)) {
            $validated['previous_affiliation_ended_unknown'] = (bool) $validated['previous_affiliation_ended_unknown'];
        }

        if ($field === 'tags' || $field === 'recruiting_tags') {
            $validated['tag_ids'] = collect($validated['tag_ids'] ?? [])->map(fn (mixed $id) => (int) $id)->unique()->values()->all();
        }

        if ($field === 'majors_of_interest') {
            $validated['majors_of_interest'] = collect($validated['majors_of_interest'] ?? [])->filter()->unique()->values()->all() ?: null;
        }

        return $validated;
    }

    protected function personAttributes(array $attributes): array
    {
        return Arr::except($attributes, array_merge($this->profileAttributeKeys(), $this->affiliationTransitionAttributeKeys()));
    }

    protected function profileAttributes(array $attributes): array
    {
        return Arr::only($attributes, $this->profileAttributeKeys());
    }

    protected function profileAttributesForUser(array $attributes, ?Person $person, User $user): array
    {
        $profileAttributes = $person?->exists
            ? $this->currentRecruitingAcademicProfileAttributes($person)
            : [];

        $requestedProfileSelection = $attributes['profile_selection'] ?? null;

        if ($requestedProfileSelection !== null && $this->canSetProfileSelection($user, $person, $requestedProfileSelection)) {
            $profileAttributes['profile_selection'] = $requestedProfileSelection;
        }

        if ($user->canEditSegment(SegmentScope::RECRUITING)) {
            $profileAttributes = array_merge($profileAttributes, Arr::only($attributes, [
                'recruited_church_id',
                'hs_grad_year',
                'origin',
                'majors_of_interest',
                'interest_level',
                'recruiter_id',
            ]));
        }

        if ($user->canEditSegment(SegmentScope::ACADEMIC)) {
            $profileAttributes = array_merge($profileAttributes, Arr::only($attributes, [
                'pbc_grad_year',
                'major_studied',
                'completion_status',
            ]));
        }

        if ($user->canEditSegment(SegmentScope::MINISTRY)) {
            if (array_key_exists('ministry_role', $attributes)) {
                $profileAttributes['ministry_role'] = $attributes['ministry_role'];
            }
        } elseif ($person?->exists) {
            $profileAttributes['ministry_role'] = $person->effectiveMinistryRole();
        }

        return $profileAttributes;
    }

    protected function currentRecruitingAcademicProfileAttributes(Person $person): array
    {
        $person->loadMissing(['recruitingProfile', 'academicProfile']);

        return [
            'profile_selection' => $this->resolveProfileSelection(null, $person->effectiveProfileStatus()),
            'hs_grad_year' => $person->effectiveHsGradYear(),
            'origin' => $person->effectiveOrigin(),
            'majors_of_interest' => $person->effectiveMajorsOfInterest(),
            'interest_level' => $person->effectiveInterestLevel(),
            'recruiter_id' => $person->effectiveRecruiterId(),
            'pbc_grad_year' => $person->effectivePbcGradYear(),
            'major_studied' => $person->effectiveMajorStudied(),
            'completion_status' => $person->effectiveCompletionStatus(),
        ];
    }

    protected function canSetProfileSelection(User $user, ?Person $person, string $profileSelection): bool
    {
        if ($person?->exists && $profileSelection !== $this->resolveProfileSelection(null, $person->effectiveProfileStatus())) {
            return $user->canEditSegment(SegmentScope::RECRUITING)
                && $user->canEditSegment(SegmentScope::ACADEMIC);
        }

        return match ($profileSelection) {
            'none' => true,
            'recruiting' => $user->canEditSegment(SegmentScope::RECRUITING),
            'application_submitted', 'current_student', 'alumni', 'former_student' => $user->canEditSegment(SegmentScope::ACADEMIC),
            default => false,
        };
    }

    protected function affiliationDateAttributes(array $attributes): array
    {
        return [
            'started_at' => [
                'year' => $attributes['affiliation_started_year'] ?? null,
                'month' => $attributes['affiliation_started_month'] ?? null,
                'day' => $attributes['affiliation_started_day'] ?? null,
            ],
            'previous_ended_unknown' => (bool) ($attributes['previous_affiliation_ended_unknown'] ?? false),
            'previous_ended_at' => [
                'year' => $attributes['previous_affiliation_ended_year'] ?? ($attributes['affiliation_started_year'] ?? null),
                'month' => $attributes['previous_affiliation_ended_month'] ?? ($attributes['affiliation_started_month'] ?? null),
                'day' => $attributes['previous_affiliation_ended_day'] ?? ($attributes['affiliation_started_day'] ?? null),
            ],
        ];
    }

    protected function affiliationTransitionAttributeKeys(): array
    {
        return [
            'affiliation_change_mode',
            'affiliation_started_year',
            'affiliation_started_month',
            'affiliation_started_day',
            'previous_affiliation_ended_unknown',
            'previous_affiliation_ended_year',
            'previous_affiliation_ended_month',
            'previous_affiliation_ended_day',
        ];
    }

    protected function profileAttributeKeys(): array
    {
        return [
            'recruited_church_id',
            'hs_grad_year',
            'pbc_grad_year',
            'major_studied',
            'ministry_role',
            'profile_selection',
            'completion_status',
            'origin',
            'majors_of_interest',
            'interest_level',
            'recruiter_id',
            'profile_context',
            'shirt_size',
            'snack_preferences',
            'bio',
            'headshot_path',
        ];
    }

    protected function loadPersonForDrawer(Person $person): Person
    {
        return $person
            ->load(['homeChurch.seniorPastor', 'spouse', 'personRoles', 'recruitingProfile.recruiter', 'recruitingProfile.tags', 'academicProfile', 'ministryProfile', 'guestSpeakerProfile', 'churchAffiliations.church', 'notes.creator', 'tags', 'campaignMembers.campaign', 'campaignMembers.currentStage', 'campaignMembers.currentAssignment.user'])
            ->loadCount(['eventSpeakers as used_speaker_event_count' => fn (Builder $query) => $query->whereIn('status', ['confirmed', 'pending'])]);
    }

    protected function personDrawerData(Person $person, ?string $drawerSnapshot = null): array
    {
        $person = $this->loadPersonForDrawer($person);

        return array_merge([
            'person' => $person,
            'timelineItems' => $this->timelineItemsFor($person),
            'drawerSnapshot' => $drawerSnapshot,
        ], $this->campaignEnrollmentOptions(request()));
    }

    protected function drawerQuickEditFields(): array
    {
        return ['email', 'phone', 'birthday', 'address', 'church', 'tags', ...$this->drawerRecruitingQuickEditFields()];
    }

    protected function drawerRecruitingQuickEditFields(): array
    {
        return ['recruiting_stage', 'recruiter', 'hs_grad_year', 'origin', 'majors_of_interest', 'recruiting_tags'];
    }

    protected function authorizeProfileFieldAccess(Request $request, Person $person, string $field): void
    {
        $this->authorizePersonEdit($request, $person);

        if ($field === 'profile_selection') {
            abort_unless($request->user()?->canEditAnySegment([SegmentScope::RECRUITING, SegmentScope::ACADEMIC]), 403);

            return;
        }

        if ($scope = $this->profileFieldScope($field)) {
            abort_unless($request->user()?->canEditSegment($scope), 403);
        }
    }

    protected function authorizePersonEdit(Request $request, Person $person): void
    {
        $this->authorizePersonAccess($request, $person);
        abort_unless($request->user()?->can(PermissionCatalog::PEOPLE_EDIT), 403);
    }

    protected function profileFieldScope(string $field): ?string
    {
        return match ($field) {
            'recruiting_stage', 'recruiter', 'hs_grad_year', 'origin', 'majors_of_interest', 'recruiting_tags' => SegmentScope::RECRUITING,
            'academic_status', 'pbc_grad_year', 'major_studied', 'completion_status' => SegmentScope::ACADEMIC,
            'ministry_role' => SegmentScope::MINISTRY,
            'guest_speaker' => SegmentScope::GUEST_SPEAKERS,
            default => null,
        };
    }

    protected function profileScope(string $profile): string
    {
        return match ($profile) {
            'recruiting' => SegmentScope::RECRUITING,
            'academic' => SegmentScope::ACADEMIC,
            'ministry' => SegmentScope::MINISTRY,
            'guest_speaker' => SegmentScope::GUEST_SPEAKERS,
            default => abort(404),
        };
    }

    protected function drawerFieldData(Person $person, string $field, bool $editing = false): array
    {
        return [
            'person' => $person,
            'field' => $field,
            'editing' => $editing,
            'recruiterOptions' => $this->recruiterOptions(),
            'tagOptions' => Tag::query()->forScope(Tag::SCOPE_PERSON)->orderBy('name')->get(['id', 'name', 'status', 'type']),
            'recruitingTagOptions' => Tag::query()->forScope(Tag::SCOPE_RECRUITING)->orderBy('name')->get(['id', 'name', 'status', 'type']),
        ];
    }

    protected function loadPersonForProfile(Person $person): Person
    {
        return $person
            ->load(['homeChurch.seniorPastor', 'spouse', 'personRoles', 'recruitingProfile.recruiter', 'recruitingProfile.tags', 'academicProfile', 'ministryProfile', 'guestSpeakerProfile', 'churchAffiliations.church', 'notes.creator', 'tags'])
            ->loadCount(['eventSpeakers as used_speaker_event_count' => fn (Builder $query) => $query->whereIn('status', ['confirmed', 'pending'])]);
    }

    protected function personProfileData(Person $person): array
    {
        $person = $this->loadPersonForProfile($person);
        $timelineItems = $this->timelineItemsFor($person);

        return [
            'person' => $person,
            'timelineItems' => $timelineItems,
            'recentActivityItems' => $timelineItems->whereIn('type', ['activity', 'event_status', 'speaker'])->take(6)->values(),
            'noteItems' => $timelineItems->where('type', 'note')->take(4)->values(),
            'tagOptions' => Tag::query()->forScope(Tag::SCOPE_PERSON)->orderBy('name')->get(['id', 'name', 'status', 'type']),
            'recruiterOptions' => $this->recruiterOptions(),
        ];
    }

    protected function profileFieldData(Person $person, string $field, bool $editing = false): array
    {
        return [
            'person' => $person,
            'field' => $field,
            'editing' => $editing,
            'recruiterOptions' => $this->recruiterOptions(),
            'tagOptions' => Tag::query()->forScope(Tag::SCOPE_PERSON)->orderBy('name')->get(['id', 'name', 'status', 'type']),
        ];
    }

    protected function profileQuickEditFields(): array
    {
        return [
            'name',
            'first_name',
            'last_name',
            'legal_first_name',
            'maiden_name',
            'gender',
            'birthday',
            'email',
            'phone',
            'address',
            'church',
            'spouse',
            'spouse_name_unlisted',
            'tags',
            'profile_selection',
            'recruiting_stage',
            'recruiter',
            'hs_grad_year',
            'origin',
            'majors_of_interest',
            'academic_status',
            'pbc_grad_year',
            'major_studied',
            'completion_status',
            'ministry_role',
            'guest_speaker',
            'source_details',
            'record_flags',
            'legacy_notes',
        ];
    }

    protected function validatedProfileFieldData(Request $request, Person $person, string $field): array
    {
        $rules = match ($field) {
            'name' => [
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
            ],
            'first_name' => ['first_name' => ['required', 'string', 'max:255']],
            'last_name' => ['last_name' => ['required', 'string', 'max:255']],
            'maiden_name' => ['maiden_name' => ['nullable', 'string', 'max:255']],
            'legal_first_name' => ['legal_first_name' => ['nullable', 'string', 'max:255']],
            'gender' => ['gender' => ['nullable', Rule::in(Person::GENDERS)]],
            'birthday' => ['birthday' => ['nullable', 'date']],
            'email' => ['email' => ['nullable', 'email', 'max:255']],
            'phone' => [
                'mobile_phone' => $this->phoneValidationRules($request, 'mobile_phone'),
                'mobile_phone_international' => ['nullable', 'boolean'],
                'home_phone' => $this->phoneValidationRules($request, 'home_phone'),
                'home_phone_international' => ['nullable', 'boolean'],
                'preferred_phone_type' => ['nullable', Rule::in(Person::PHONE_TYPES)],
                'clear_unclassified_phone' => ['nullable', 'boolean'],
                'phones' => ['nullable', 'array', 'max:2'],
                'phones.*' => ['array'],
                'phones.*.number' => $this->phoneEditorNumberValidationRules($request),
                'phones.*.type' => ['nullable', Rule::in(Person::PHONE_TYPES)],
                'phones.*.international' => ['nullable', 'boolean'],
                'preferred_phone_index' => ['nullable', 'integer', Rule::in([0, 1])],
                'phone_editor_submitted' => ['nullable', 'boolean'],
            ],
            'address' => [
                'address_street' => ['nullable', 'string', 'max:255'],
                'address_city' => ['nullable', 'string', 'max:255'],
                'address_state' => ['nullable', 'string', 'size:2'],
                'address_zip' => ['nullable', 'string', 'max:20'],
            ],
            'church' => array_merge([
                'home_church_id' => ['nullable', 'exists:churches,id'],
            ], $this->affiliationTransitionRules()),
            'spouse' => [
                'spouse_id' => ['nullable', 'exists:people,id', Rule::notIn([$person->id])],
            ],
            'spouse_name_unlisted' => ['spouse_name_unlisted' => ['nullable', 'string', 'max:255']],
            'tags' => [
                'tag_ids' => ['nullable', 'array'],
                'tag_ids.*' => ['integer', Rule::exists('tags', 'id')],
            ],
            'profile_selection' => ['profile_selection' => ['required', Rule::in($this->profileSelectionOptions())]],
            'recruiting_stage' => ['engagement_stage' => ['required', Rule::in(array_values(Person::RECRUITING_ENGAGEMENT_STAGES))]],
            'recruiter' => ['recruiter_id' => $this->recruiterValidationRules()],
            'hs_grad_year' => ['hs_grad_year' => ['nullable', 'integer', 'between:1900,2100']],
            'origin' => ['origin' => ['nullable', Rule::in(Person::ORIGINS)]],
            'majors_of_interest' => [
                'majors_of_interest' => ['nullable', 'array'],
                'majors_of_interest.*' => ['required', Rule::in(Person::MAJORS_OF_INTEREST)],
            ],
            'academic_status' => ['student_status' => ['required', Rule::in(['application_submitted', 'current_student', 'alumni', 'former_student'])]],
            'pbc_grad_year' => ['pbc_grad_year' => ['nullable', 'integer', 'between:1900,2100']],
            'major_studied' => ['major_studied' => ['nullable', Rule::in(Person::MAJORS_OF_INTEREST)]],
            'completion_status' => ['completion_status' => ['nullable', Rule::in(Person::COMPLETION_STATUSES)]],
            'ministry_role' => array_merge([
                'ministry_role' => ['nullable', Rule::in(array_keys(Person::MINISTRY_ROLE_OPTIONS))],
            ], $this->affiliationTransitionRules()),
            'guest_speaker' => [
                'shirt_size' => ['nullable', 'string', 'max:50'],
                'snack_preferences' => ['nullable', 'string', 'max:1000'],
                'bio' => ['nullable', 'string'],
                'headshot_path' => ['nullable', 'string', 'max:2048'],
            ],
            'source_details' => [
                'card_photo_url' => ['nullable', 'url', 'max:2048'],
                'submitted_by' => ['nullable', 'string', 'max:255'],
                'nationality' => ['nullable', 'string', 'max:255'],
            ],
            'record_flags' => [
                'mailing_list' => ['nullable', 'boolean'],
                'unsubscribe_flags' => ['nullable', 'string', 'max:1000'],
                'visibility' => ['nullable', 'string', 'max:50'],
                'is_minor' => ['nullable', 'boolean'],
                'searchable' => ['nullable', 'boolean'],
            ],
            'legacy_notes' => ['notes' => ['nullable', 'string']],
            default => abort(404),
        };

        $validated = $request->validate($rules);

        if ($field === 'phone') {
            $validated = $request->boolean('phone_editor_submitted')
                ? $this->normalizePhoneEditorData($validated)
                : $this->normalizeTypedPhoneData($request, $person, $validated);
        }

        if ($field === 'address' && array_key_exists('address_state', $validated) && filled($validated['address_state'])) {
            $validated['address_state'] = strtoupper($validated['address_state']);
        }

        if (in_array($field, ['church', 'ministry_role'], true) && array_key_exists('previous_affiliation_ended_unknown', $validated)) {
            $validated['previous_affiliation_ended_unknown'] = (bool) $validated['previous_affiliation_ended_unknown'];
        }

        if ($field === 'spouse' && array_key_exists('spouse_id', $validated)) {
            $validated['spouse_id'] = filled($validated['spouse_id']) ? (int) $validated['spouse_id'] : null;
        }

        if ($field === 'tags') {
            $validated['tag_ids'] = collect($validated['tag_ids'] ?? [])->map(fn (mixed $id) => (int) $id)->unique()->values()->all();
        }

        if ($field === 'majors_of_interest') {
            $validated['majors_of_interest'] = collect($validated['majors_of_interest'] ?? [])->filter()->unique()->values()->all() ?: null;
        }

        if ($field === 'record_flags') {
            $validated['mailing_list'] = $request->boolean('mailing_list');
            $validated['is_minor'] = $request->boolean('is_minor');
            $validated['searchable'] = $request->boolean('searchable');
            $validated['visibility'] = trim((string) ($validated['visibility'] ?? '')) ?: 'normal';
            $validated['unsubscribe'] = collect(preg_split('/[,\n]+/', (string) ($validated['unsubscribe_flags'] ?? '')) ?: [])
                ->map(fn (string $flag) => mb_strtolower(trim($flag)))
                ->filter()
                ->unique()
                ->values()
                ->all() ?: null;
            unset($validated['unsubscribe_flags']);
        }

        return $validated;
    }

    protected function phoneValidationRules(Request $request, string $field): array
    {
        return [
            'nullable',
            'string',
            'max:50',
            function (string $attribute, mixed $value, \Closure $fail) use ($request, $field): void {
                if (blank($value)) {
                    return;
                }

                $isInternational = $request->boolean($field.'_international');

                if ($isInternational && ! PhoneNumber::isValidInternationalNumber($value)) {
                    $fail('The phone number must include a valid country code and no more than 15 digits.');
                }

                if (! $isInternational && ! PhoneNumber::isValidUsNumber($value)) {
                    $fail('The phone number must be a 10-digit US number.');
                }
            },
        ];
    }

    protected function phoneEditorNumberValidationRules(Request $request): array
    {
        return [
            'nullable',
            'string',
            'max:50',
            function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                if (blank($value)) {
                    return;
                }

                preg_match('/^phones\.(\d+)\.number$/', $attribute, $matches);
                $isInternational = $request->boolean('phones.'.($matches[1] ?? 0).'.international');

                if ($isInternational && ! PhoneNumber::isValidInternationalNumber($value)) {
                    $fail('The phone number must include a valid country code and no more than 15 digits.');
                }

                if (! $isInternational && ! PhoneNumber::isValidUsNumber($value)) {
                    $fail('The phone number must be a 10-digit US number.');
                }
            },
        ];
    }

    protected function normalizePhoneEditorData(array $validated): array
    {
        $rows = collect($validated['phones'] ?? [])
            ->map(function (array $row, int $index): array {
                $type = in_array($row['type'] ?? null, Person::PHONE_TYPES, true) ? $row['type'] : null;

                return [
                    'index' => $index,
                    'number' => PhoneNumber::normalize($row['number'] ?? null, (bool) ($row['international'] ?? false)),
                    'type' => $type,
                ];
            })
            ->filter(fn (array $row) => filled($row['number']))
            ->values();

        if ($rows->count() === 2) {
            $rows->each(function (array $row): void {
                if ($row['type'] === null) {
                    throw ValidationException::withMessages([
                        'phones.'.$row['index'].'.type' => 'Choose Cell or Home when storing two numbers.',
                    ]);
                }
            });

            if ($rows->pluck('type')->unique()->count() !== 2) {
                throw ValidationException::withMessages([
                    'phones' => 'Two phone numbers must be one Cell and one Home.',
                ]);
            }
        }

        $phoneAttributes = [
            'phone' => null,
            'mobile_phone' => null,
            'home_phone' => null,
            'preferred_phone_type' => null,
        ];

        if ($rows->count() === 1) {
            $row = $rows->first();

            if ($row['type'] === null) {
                $phoneAttributes['phone'] = $row['number'];
            } else {
                $phoneAttributes[$row['type'].'_phone'] = $row['number'];
                $phoneAttributes['preferred_phone_type'] = $row['type'];
            }
        } elseif ($rows->count() === 2) {
            foreach ($rows as $row) {
                $phoneAttributes[$row['type'].'_phone'] = $row['number'];
            }

            $preferredIndex = (int) ($validated['preferred_phone_index'] ?? $rows->first()['index']);
            $preferredRow = $rows->firstWhere('index', $preferredIndex) ?? $rows->first();
            $phoneAttributes['preferred_phone_type'] = $preferredRow['type'];
        }

        unset($validated['phones'], $validated['preferred_phone_index'], $validated['phone_editor_submitted']);

        return array_merge($validated, $phoneAttributes);
    }

    protected function normalizeTypedPhoneData(Request $request, ?Person $person, array $validated): array
    {
        foreach (Person::PHONE_TYPES as $type) {
            $field = $type.'_phone';
            $validated[$field] = PhoneNumber::normalize($validated[$field] ?? null, (bool) ($validated[$field.'_international'] ?? false));
            unset($validated[$field.'_international']);
        }

        $hasMobile = filled($validated['mobile_phone']);
        $hasHome = filled($validated['home_phone']);

        if ($hasMobile && $hasHome && ! in_array($validated['preferred_phone_type'] ?? null, Person::PHONE_TYPES, true)) {
            throw ValidationException::withMessages([
                'preferred_phone_type' => 'Choose which phone number is preferred.',
            ]);
        }

        if ($hasMobile || $hasHome || $person?->hasTypedPhones() || $request->boolean('clear_unclassified_phone')) {
            $validated['phone'] = null;
        }

        unset($validated['clear_unclassified_phone']);

        return $validated;
    }

    protected function affiliationTransitionRules(): array
    {
        return [
            'affiliation_change_mode' => ['nullable', Rule::in(['correction', 'history'])],
            'affiliation_started_year' => ['nullable', 'integer', 'between:1800,2200'],
            'affiliation_started_month' => ['nullable', 'integer', 'between:1,12'],
            'affiliation_started_day' => ['nullable', 'integer', 'between:1,31'],
            'previous_affiliation_ended_unknown' => ['nullable', 'boolean'],
            'previous_affiliation_ended_year' => ['nullable', 'integer', 'between:1800,2200'],
            'previous_affiliation_ended_month' => ['nullable', 'integer', 'between:1,12'],
            'previous_affiliation_ended_day' => ['nullable', 'integer', 'between:1,31'],
        ];
    }

    protected function validatedProfileCreationData(Request $request, string $profile): array
    {
        $rules = match ($profile) {
            'recruiting' => [
                'engagement_stage' => ['required', Rule::in(array_values(Person::RECRUITING_ENGAGEMENT_STAGES))],
                'recruiter_id' => $this->recruiterValidationRules(),
                'hs_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
                'origin' => ['nullable', Rule::in(Person::ORIGINS)],
                'majors_of_interest' => ['nullable', 'array'],
                'majors_of_interest.*' => ['required', Rule::in(Person::MAJORS_OF_INTEREST)],
            ],
            'academic' => [
                'student_status' => ['required', Rule::in(['application_submitted', 'current_student', 'alumni', 'former_student'])],
                'pbc_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
                'major_studied' => ['nullable', Rule::in(Person::MAJORS_OF_INTEREST)],
                'completion_status' => ['nullable', Rule::in(Person::COMPLETION_STATUSES)],
            ],
            'ministry' => array_merge([
                'ministry_role' => ['required', Rule::in(array_values(array_diff(array_keys(Person::MINISTRY_ROLE_OPTIONS), ['member'])))],
                'home_church_id' => ['nullable', 'exists:churches,id'],
            ], $this->affiliationTransitionRules()),
            'guest_speaker' => [
                'shirt_size' => ['nullable', 'string', 'max:50'],
                'snack_preferences' => ['nullable', 'string', 'max:1000'],
                'bio' => ['nullable', 'string'],
                'headshot_path' => ['nullable', 'string', 'max:2048'],
            ],
            default => abort(404),
        };

        $validated = $request->validate($rules);

        if ($profile === 'majors_of_interest' || $profile === 'recruiting') {
            $validated['majors_of_interest'] = collect($validated['majors_of_interest'] ?? [])->filter()->unique()->values()->all() ?: null;
        }

        if ($profile === 'ministry' && array_key_exists('previous_affiliation_ended_unknown', $validated)) {
            $validated['previous_affiliation_ended_unknown'] = (bool) $validated['previous_affiliation_ended_unknown'];
        }

        return $validated;
    }

    protected function recruiterValidationRules(): array
    {
        return [
            'nullable',
            'integer',
            function (string $attribute, mixed $value, \Closure $fail) {
                if (! filled($value)) {
                    return;
                }

                if (! $this->activeRecruiterExists($value)) {
                    $fail('The selected recruiter must be an active Recruiting user.');
                }
            },
        ];
    }

    protected function applyProfileFieldUpdate(Request $request, Person $person, string $field, array $attributes): void
    {
        if (in_array($field, ['recruiting_stage', 'recruiter', 'hs_grad_year', 'origin', 'majors_of_interest'], true)) {
            abort_unless($person->hasActiveRecruitingProfile(), 404);

            $columnMap = [
                'recruiting_stage' => ['engagement_stage'],
                'recruiter' => ['recruiter_id'],
                'hs_grad_year' => ['hs_grad_year'],
                'origin' => ['origin'],
                'majors_of_interest' => ['majors_of_interest'],
            ];

            $person->recruitingProfile()->update(Arr::only($attributes, $columnMap[$field]));
            $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile']);
            $person->syncRoles($person->derivedRoles());

            return;
        }

        if (in_array($field, ['academic_status', 'pbc_grad_year', 'major_studied', 'completion_status'], true)) {
            $columnMap = [
                'academic_status' => ['student_status'],
                'pbc_grad_year' => ['pbc_grad_year'],
                'major_studied' => ['major_studied'],
                'completion_status' => ['completion_status'],
            ];

            $person->academicProfile()->updateOrCreate([], Arr::only($attributes, $columnMap[$field]));
            $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile']);
            $person->syncRoles($person->derivedRoles());

            return;
        }

        if ($field === 'profile_selection') {
            $this->applyProfileSelection($person, $attributes['profile_selection']);
            $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile']);
            $person->syncRoles($person->derivedRoles());

            return;
        }

        if ($field === 'ministry_role') {
            $originalChurchId = $person->home_church_id;
            $originalRole = $person->effectiveMinistryRole() ?: 'member';
            $newRole = $attributes['ministry_role'] ?: null;

            if ($newRole && $newRole !== 'member') {
                $person->ministryProfile()->updateOrCreate([], ['primary_role' => $newRole]);
            } else {
                $person->ministryProfile()->delete();
                $newRole = 'member';
            }

            $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
            $person->syncCurrentChurchAffiliation(
                $attributes['affiliation_change_mode'] ?? null,
                $this->affiliationDateAttributes($attributes),
                $originalChurchId,
                $originalRole,
                $newRole,
            );
            $person->syncRoles($person->derivedRoles());

            return;
        }

        if ($field === 'guest_speaker') {
            $person->guestSpeakerProfile()->updateOrCreate([], $attributes);

            return;
        }

        if ($field === 'tags') {
            $person->tags()->sync(
                collect($attributes['tag_ids'] ?? [])
                    ->mapWithKeys(fn (int $id) => [$id => ['source' => 'manual']])
                    ->all()
            );

            return;
        }

        if ($field === 'church') {
            $originalChurchId = $person->home_church_id;
            $originalRole = $person->effectiveMinistryRole() ?: 'member';

            DB::transaction(function () use ($person, $attributes, $originalChurchId, $originalRole): void {
                if ((int) ($originalChurchId ?? 0) !== (int) ($attributes['home_church_id'] ?? 0)) {
                    app(SeniorPastorAssignmentService::class)->clearForPerson($person);
                }

                $person->update(Arr::only($attributes, ['home_church_id']));
                $person->syncCurrentChurchAffiliation(
                    $attributes['affiliation_change_mode'] ?? null,
                    $this->affiliationDateAttributes($attributes),
                    $originalChurchId,
                    $originalRole,
                    null,
                );
                $person->syncSpouseRelationshipFromLegacy();
            });
            $person->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
            $person->syncRecruitedChurchFromChurchForRecruitingOnly();
            $person->syncRoles($person->derivedRoles());

            return;
        }

        if ($field === 'spouse') {
            $person->update(Arr::only($attributes, ['spouse_id']));
            $person->syncSpouseRelationshipFromLegacy();

            return;
        }

        $person->update($attributes);
    }

    protected function applyProfileSelection(Person $person, string $profileSelection): void
    {
        if ($profileSelection === 'recruiting') {
            $person->academicProfile()->whereNull('inactive_at')->update([
                'inactive_at' => now(),
                'inactive_reason' => 'other',
            ]);
            $person->recruitingProfile()->updateOrCreate([], [
                'engagement_stage' => $person->recruitingProfile?->engagement_stage ?: Person::DEFAULT_RECRUITING_ENGAGEMENT_STAGE,
            ]);

            return;
        }

        if (in_array($profileSelection, ['application_submitted', 'current_student', 'alumni', 'former_student'], true)) {
            $person->academicProfile()->updateOrCreate([], [
                'student_status' => $profileSelection,
                'inactive_at' => null,
                'inactive_reason' => null,
            ]);
            $person->recruitingProfile()->active()->update([
                'inactive_at' => now(),
                'inactive_reason' => 'converted_to_academic',
            ]);

            return;
        }

        $person->academicProfile()->whereNull('inactive_at')->update([
            'inactive_at' => now(),
            'inactive_reason' => 'other',
        ]);
        $person->recruitingProfile()->whereNull('inactive_at')->delete();
    }

    protected function timelineItemsFor(Person $person): Collection
    {
        return app(PersonTimeline::class)->itemsFor($person);
    }

    protected function drawerEditData(Person $person): array
    {
        return [
            'person' => $person->load(['personRoles', 'recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations', 'tags']),
            'genders' => Person::GENDERS,
            'relationshipStatuses' => Person::RELATIONSHIP_STATUSES,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'interestLevels' => Person::INTEREST_LEVELS,
            'recruiterOptions' => $this->recruiterOptions(),
        ];
    }

    protected function historySnapshot(Person $person): array
    {
        return [
            'home_church_id' => $person->home_church_id,
            'engagement_stage' => $person->recruitingProfile?->engagement_stage,
            'recruiter_id' => $person->recruitingProfile?->recruiter_id,
            'hs_grad_year' => $person->recruitingProfile?->hs_grad_year,
            'origin' => $person->recruitingProfile?->origin,
            'majors_of_interest' => $person->recruitingProfile?->majors_of_interest,
            'student_status' => $person->academicProfile?->student_status,
            'pbc_grad_year' => $person->academicProfile?->pbc_grad_year,
            'major_studied' => $person->academicProfile?->major_studied,
            'completion_status' => $person->academicProfile?->completion_status,
            'ministry_role' => $person->ministryProfile?->primary_role,
        ];
    }

    protected function recordAttributeChanges(Person $person, string $eventType, array $before, array $after, Request $request, ?Model $subject = null): void
    {
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field) {
            app(PersonHistoryRecorder::class)->recordIfChanged(
                $person,
                $eventType,
                $field,
                $before[$field] ?? null,
                $after[$field] ?? null,
                $this->historyFieldLabel($field),
                $subject,
                $request->user(),
            );
        }
    }

    protected function historyFieldLabel(string $field): string
    {
        return match ($field) {
            'home_church_id' => 'Home church',
            'engagement_stage' => 'Recruiting stage',
            'recruiter_id' => 'Recruiter',
            'hs_grad_year' => 'High school graduation year',
            'origin' => 'Origin',
            'majors_of_interest' => 'Majors of interest',
            'student_status' => 'Student status',
            'pbc_grad_year' => 'PBC graduation year',
            'major_studied' => 'Major studied',
            'completion_status' => 'Completion status',
            'ministry_role' => 'Ministry role',
            default => str($field)->replace('_', ' ')->title()->toString(),
        };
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

    protected function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }

    protected function applyIndexFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $query->searchNameContact($filters['search']);
            })
            ->when($filters['tag_ids'] !== [], fn (Builder $query) => $query->whereHas('tags', fn (Builder $tagQuery) => $tagQuery->active()->forScope(Tag::SCOPE_PERSON)->whereIn('tags.id', collect($filters['tag_ids'])->map(fn (mixed $id) => (int) $id)->filter()->all())))
            ->when($filters['profiles'] !== [], fn (Builder $query) => $this->applyProfileFilter($query, $filters['profiles']))
            ->when($filters['home_church_ids'] !== [], fn (Builder $query) => $query->whereIn('home_church_id', collect($filters['home_church_ids'])->map(fn (mixed $id) => (int) $id)->filter()->all()))
            ->when($filters['church_status'] === 'has', fn (Builder $query) => $query->whereNotNull('home_church_id'))
            ->when($filters['church_status'] === 'none', fn (Builder $query) => $query->whereNull('home_church_id'))
            ->when($filters['states'] !== [], fn (Builder $query) => $query->whereHas('homeChurch', fn (Builder $churchQuery) => $churchQuery->whereIn('address_state', $filters['states'])))
            ->when($filters['origin'] !== '', fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->where('origin', $filters['origin'])))
            ->when($filters['interest_levels'] !== [], fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->whereIn('engagement_stage', collect($filters['interest_levels'])->map(fn (string $level) => Person::stageFromInterestLevel($level))->filter()->all())))
            ->when($this->hasRecruiterFilter($filters), fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $this->applyRecruiterFilter($profileQuery, $filters)))
            ->when($this->hasSchoolYearFilter($filters), fn (Builder $query) => $this->applySchoolYearFilter($query, $filters))
            ->when($filters['majors'] !== [], fn (Builder $query) => $query->whereHas('recruitingProfile', function (Builder $profileQuery) use ($filters) {
                $profileQuery->where(function (Builder $majorQuery) use ($filters) {
                    collect($filters['majors'])->each(fn (string $major) => $majorQuery->orWhereJsonContains('majors_of_interest', $major));
                });
            }))
            ->when($filters['gender'] !== '', fn (Builder $query) => $query->where('gender', $filters['gender']))
            ->when($this->hasAgeRange($filters), fn (Builder $query) => $this->applyAgeRangeFilter($query, $filters))
            ->when($filters['ministry_role'] !== [], fn (Builder $query) => $query->whereHas('ministryProfile', fn (Builder $profileQuery) => $profileQuery->whereIn('primary_role', $filters['ministry_role'])))
            ->when($filters['event_year_ids'] !== [], fn (Builder $query) => $query->whereHas('eventAttendances', fn (Builder $attendanceQuery) => $attendanceQuery
                ->whereIn('event_year_id', $filters['event_year_ids'])
                ->where('status', 'attended')))
            ->when($filters['campaign_ids'] !== [], fn (Builder $query) => $query->whereHas('campaignMembers', fn (Builder $memberQuery) => $memberQuery
                ->whereIn('campaign_id', $filters['campaign_ids'])
                ->whereNull('inactive_at')))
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

    protected function hasRecruiterFilter(array $filters): bool
    {
        return $this->normalizedIntegerSet($filters['recruiter_ids']) !== [] || collect($filters['recruiter_ids'])->contains(fn (mixed $value) => (string) $value === self::UNASSIGNED_RECRUITER_FILTER);
    }

    protected function applyRecruiterFilter(Builder $query, array $filters): Builder
    {
        $recruiterIds = $this->normalizedIntegerSet($filters['recruiter_ids']);
        $includeUnassigned = collect($filters['recruiter_ids'])->contains(fn (mixed $value) => (string) $value === self::UNASSIGNED_RECRUITER_FILTER);

        return $query->where(function (Builder $recruiterQuery) use ($recruiterIds, $includeUnassigned) {
            if ($recruiterIds !== []) {
                $recruiterQuery->whereIn('recruiter_id', $recruiterIds);
            }

            if ($includeUnassigned) {
                $recruiterIds === []
                    ? $recruiterQuery->whereNull('recruiter_id')
                    : $recruiterQuery->orWhereNull('recruiter_id');
            }
        });
    }

    protected function hasSchoolYearFilter(array $filters): bool
    {
        return $filters['hs_grad_years'] !== [] || $filters['hs_grad_year_groups'] !== [];
    }

    protected function applySchoolYearFilter(Builder $query, array $filters): Builder
    {
        $exactYears = $this->normalizedIntegerSet($filters['hs_grad_years']);
        $groups = $filters['hs_grad_year_groups'];

        return $query->whereHas('recruitingProfile', function (Builder $profileQuery) use ($exactYears, $groups) {
            $profileQuery->where(function (Builder $yearQuery) use ($exactYears, $groups) {
                $hasCondition = false;

                if ($exactYears !== []) {
                    $yearQuery->whereIn('hs_grad_year', $exactYears);
                    $hasCondition = true;
                }

                if (in_array(self::HS_GRAD_YEAR_GROUP_OLDER, $groups, true)) {
                    $hasCondition
                        ? $yearQuery->orWhere('hs_grad_year', '<=', self::OLDER_HS_GRAD_YEAR_CUTOFF)
                        : $yearQuery->where('hs_grad_year', '<=', self::OLDER_HS_GRAD_YEAR_CUTOFF);
                    $hasCondition = true;
                }

                if (in_array(self::HS_GRAD_YEAR_GROUP_MISSING, $groups, true)) {
                    $hasCondition
                        ? $yearQuery->orWhereNull('hs_grad_year')
                        : $yearQuery->whereNull('hs_grad_year');
                }
            });
        });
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

    protected function normalizedStringSet(array $values, array $allowed): array
    {
        return collect($values)
            ->map(fn (mixed $value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '' && in_array($value, $allowed, true))
            ->unique()
            ->values()
            ->all();
    }

    protected function normalizedIntegerSet(array $values): array
    {
        return collect($values)
            ->map(fn (mixed $value) => $this->positiveInteger($value))
            ->filter(fn (?int $value) => $value !== null)
            ->unique()
            ->values()
            ->all();
    }

    protected function gradYearForGrade(int $grade): int
    {
        return $this->schoolYearEnd() + 12 - $grade;
    }

    protected function gradeLabel(int $grade): string
    {
        $suffix = match ($grade) {
            11, 12, 13 => 'th',
            default => match ($grade % 10) {
                1 => 'st',
                2 => 'nd',
                3 => 'rd',
                default => 'th',
            },
        };

        return $grade.$suffix.' grade';
    }

    protected function schoolYearEnd(): int
    {
        return now()->month >= 7 ? now()->year + 1 : now()->year;
    }

    protected function applyProfileFilter(Builder $query, array $profiles): Builder
    {
        $profiles = collect($profiles)
            ->intersect(array_keys($this->peopleProfileOptions()))
            ->values();

        if ($profiles->isEmpty()) {
            return $query;
        }

        return $query->where(function (Builder $profileQuery) use ($profiles) {
            foreach ($profiles as $profile) {
                match ($profile) {
                    'recruiting' => $profileQuery->orWhereHas('recruitingProfile'),
                    'ministry' => $profileQuery->orWhereHas('ministryProfile'),
                    'academic' => $profileQuery->orWhereHas('academicProfile'),
                    'guest_speaker' => $profileQuery->orWhereHas('guestSpeakerProfile'),
                    'none' => $profileQuery
                        ->orWhere(function (Builder $noneQuery) {
                            $noneQuery
                                ->whereDoesntHave('recruitingProfile')
                                ->whereDoesntHave('ministryProfile')
                                ->whereDoesntHave('academicProfile')
                                ->whereDoesntHave('guestSpeakerProfile');
                        }),
                };
            }
        });
    }

    protected function profileSelectionOptions(): array
    {
        return ['none', 'recruiting', 'application_submitted', 'current_student', 'alumni', 'former_student'];
    }

    protected function resolveProfileSelection(?string $selectedProfile, ?string $currentStatus = null): string
    {
        if ($selectedProfile !== null && $selectedProfile !== '') {
            return $selectedProfile;
        }

        if ($currentStatus === 'prospect') {
            return 'recruiting';
        }

        if (in_array($currentStatus, ['application_submitted', 'current_student', 'alumni', 'former_student'], true)) {
            return $currentStatus;
        }

        return 'none';
    }
}
