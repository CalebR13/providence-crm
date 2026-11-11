<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\EmailBroadcast;
use App\Models\Event;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\GuestSpeakerProfile;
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

class GuestSpeakerController extends Controller
{
    private const USED_STATUSES = ['confirmed', 'pending'];

    public function index(Request $request): View
    {
        $data = $this->tableState($request);
        $baseQuery = Person::query()->whereHas('guestSpeakerProfile');

        $people = $this->applySort($this->applyFilters($this->withSpeakerMetrics(clone $baseQuery, $data['filters']), $data['filters']), $data['sort'], $data['sortableColumns'])
            ->with([
                'homeChurch:id,name,address_city,address_state',
                'academicProfile:id,person_id,pbc_grad_year',
                'ministryProfile:id,person_id,primary_role',
                'guestSpeakerProfile:id,person_id,bio,snack_preferences,shirt_size',
                'guestSpeakerProfile.tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status'),
                'eventSpeakers.eventYear.event',
            ])
            ->paginate($data['perPage'])
            ->withQueryString();

        return view('segments.guest-speakers.index', array_merge($data, $this->campaignEnrollmentOptions($request), [
            'people' => $people,
            'stats' => [
                'guest_speakers' => (clone $baseQuery)->count(),
                'not_used_two_years' => $this->notUsedSinceQuery(clone $baseQuery, 2)->count(),
                'not_used_three_years' => $this->notUsedSinceQuery(clone $baseQuery, 3)->count(),
                'pending' => (clone $baseQuery)->whereHas('eventSpeakers', fn (Builder $query) => $query->where('status', 'pending'))->count(),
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
        return view('segments.guest-speakers._filters-drawer', array_merge($this->tableState($request), $this->filterOptions()));
    }

    public function bulkEmails(Request $request): JsonResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $excludedIds = $this->selectedIds($request, 'exclude_ids');

        $emails = $this->applyFilters($this->withSpeakerMetrics(Person::query()->whereHas('guestSpeakerProfile'), $filters), $filters)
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
        $exportColumns = $this->resolveExportColumns($request, $this->guestSpeakerExportColumns(), ['name', 'ministry_role', 'home_church', 'event_count', 'years_spoken', 'most_recent_year', 'most_recent_event', 'events', 'email', 'phone']);
        $query = $this->withSpeakerMetrics(Person::query()->whereHas('guestSpeakerProfile'), $filters)
            ->with(['homeChurch', 'academicProfile', 'ministryProfile', 'guestSpeakerProfile.tags' => fn ($query) => $query->active(), 'eventSpeakers.eventYear.event', 'externalReferences']);

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            $query->whereKey($ids->all());
        }

        return $this->streamCsvExport(
            $query,
            $exportColumns,
            'guest-speakers-export-'.now()->format('Y-m-d-His').'.csv',
            fn (Builder $query) => $query->orderBy('last_name')->orderBy('first_name')
        );
    }

    public function bulkBroadcast(Request $request): RedirectResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $query = $this->bulkSelectionQuery(
            $request,
            $this->withSpeakerMetrics(Person::query()->whereHas('guestSpeakerProfile'), $filters),
            fn (Builder $query) => $this->applyFilters($query, $filters),
        );

        return $this->startBroadcast($request, EmailBroadcast::SOURCE_GUEST_SPEAKERS, $this->bulkBroadcastSummary($request), $query);
    }

    public function bulkApplyTag(Request $request): RedirectResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $validated = $this->validateBulkApplyTagRequest($request);
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = Person::query()->whereHas('guestSpeakerProfile');

        if ($validated['selection_mode'] === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            if ($ids->isEmpty()) {
                return back()->withErrors(['selection' => 'Select at least one guest speaker.']);
            }

            $query->whereKey($ids->all());
        }

        $tag = Tag::query()->active()->forScope(Tag::SCOPE_GUEST_SPEAKER)->findOrFail((int) $validated['bulk_tag_id']);
        $updated = $this->applyBulkTagToProfiles($query, $tag, GuestSpeakerProfile::class, $request->user());

        return back()->with('status', $this->bulkApplyTagStatus($tag, $updated));
    }

    public function bulkCampaign(Request $request, CampaignEnrollmentService $service): RedirectResponse
    {
        $filters = $this->resolveFilters($request, $this->filterDefaults());
        $ids = $this->selectedIds($request, 'ids');
        $excludedIds = $this->selectedIds($request, 'exclude_ids');
        $query = $this->withSpeakerMetrics(Person::query()->whereHas('guestSpeakerProfile'), $filters);

        if ($request->input('selection_mode') === 'all') {
            $query = $this->applyFilters($query, $filters)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        } else {
            abort_if($ids->isEmpty(), 422, 'Select at least one guest speaker.');
            $query->whereKey($ids->all());
        }

        return $this->enrollPeopleInCampaign($request, $query, $service);
    }

    protected function tableState(Request $request): array
    {
        $resource = 'guest-speakers';
        $currentView = $this->resolveCurrentView($request, $resource);
        $perPage = $this->resolvePerPage($request, $currentView);
        $availableColumns = $this->guestSpeakerColumns();
        $defaultColumns = ['name', 'ministry_role', 'home_church', 'event_count', 'years_spoken', 'most_recent_year', 'most_recent_event', 'events', 'email', 'phone'];
        $sortableColumns = $this->guestSpeakerSortableColumns();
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
            'exportColumns' => $this->exportColumnOptions($this->guestSpeakerExportColumns()),
            'sortableColumns' => $sortableColumns,
            'sort' => $this->resolveSort($request, $sortableColumns, 'most_recent_year', 'asc', $currentView),
            'density' => $this->resolveTableDensity($request, $resource),
            'densityCookieName' => $this->tableDensityCookieName($request, $resource),
            'savedViews' => $this->savedViewsFor($request, $resource),
            'currentView' => $currentView,
            'systemViews' => $this->guestSpeakerSystemViews(),
            'selectedChurches' => $this->selectedFilterChurches($filters),
            'selectedEvent' => $this->selectedEvent($filters),
            'selectedEventYear' => $this->selectedEventYear($filters),
            'tagOptions' => Tag::query()
                ->active()
                ->forScope(Tag::SCOPE_GUEST_SPEAKER)
                ->orderBy('name')
                ->get(['id', 'name']),
        ];
    }

    protected function filterOptions(): array
    {
        return [
            'events' => Event::query()->orderBy('name')->get(['id', 'name']),
            'eventYears' => EventYear::query()->with('event:id,name')->orderByDesc('year')->orderBy('name')->get(['id', 'event_id', 'year', 'name']),
            'years' => EventYear::query()->distinct()->orderByDesc('year')->pluck('year'),
            'pbcGradYears' => Person::query()
                ->join('academic_profiles', 'academic_profiles.person_id', '=', 'people.id')
                ->whereHas('guestSpeakerProfile')
                ->whereNotNull('academic_profiles.pbc_grad_year')
                ->distinct()
                ->orderByDesc('academic_profiles.pbc_grad_year')
                ->pluck('academic_profiles.pbc_grad_year'),
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'genders' => Person::GENDERS,
            'speakerStatuses' => EventSpeaker::STATUSES,
        ];
    }

    protected function filterDefaults(): array
    {
        return [
            'search' => '',
            'event_id' => '',
            'event_year_id' => '',
            'year' => '',
            'status' => '',
            'not_spoken_in_last' => '',
            'not_spoken_since' => '',
            'max_used_count' => '',
            'ministry_role' => '',
            'gender' => '',
            'pbc_grad_year' => '',
            'pbc_grad' => '',
            'home_church_id' => '',
            'missing_contact' => '',
        ];
    }

    protected function guestSpeakerColumns(): array
    {
        return [
            'name' => 'Name',
            'ministry_role' => 'Ministry Role',
            'home_church' => 'Church',
            'gender' => 'Gender',
            'pbc_grad_year' => 'PBC Grad',
            'event_count' => 'Used Count',
            'years_spoken' => 'Years Spoken',
            'first_year' => 'First Year',
            'most_recent_year' => 'Most Recent Year',
            'most_recent_event' => 'Most Recent Event',
            'events' => 'Events',
            'preferences' => 'Preferences',
            'email' => 'Email',
            'phone' => 'Phone',
            'updated_at' => 'Updated',
        ];
    }

    protected function guestSpeakerExportColumns(): array
    {
        return [
            'Identity' => [
                'id' => ['label' => 'ID', 'value' => fn (Person $person) => $person->id],
                'name' => ['label' => 'Full Name', 'value' => fn (Person $person) => $person->full_name],
                'full_name_reversed' => ['label' => 'Full Name Reversed', 'value' => fn (Person $person) => collect([$person->last_name, $person->first_name])->filter()->join(', ')],
                'first_name' => ['label' => 'First Name', 'value' => fn (Person $person) => $person->first_name],
                'last_name' => ['label' => 'Last Name', 'value' => fn (Person $person) => $person->last_name],
                'gender' => ['label' => 'Gender', 'value' => fn (Person $person) => $this->csvTitle($person->gender)],
            ],
            'Speaker' => [
                'ministry_role' => ['label' => 'Ministry Role', 'value' => fn (Person $person) => $person->ministry_role_label],
                'pbc_grad_year' => ['label' => 'PBC Grad', 'value' => fn (Person $person) => $person->effectivePbcGradYear()],
                'event_count' => ['label' => 'Used Count', 'value' => fn (Person $person) => $person->used_event_count ?? $this->usedEventSpeakers($person->eventSpeakers)->count()],
                'years_spoken' => ['label' => 'Years Spoken', 'value' => fn (Person $person) => $this->usedEventSpeakers($person->eventSpeakers)->pluck('eventYear.year')->filter()->unique()->sortDesc()->join(', ')],
                'first_year' => ['label' => 'First Year', 'value' => fn (Person $person) => $person->first_used_year],
                'most_recent_year' => ['label' => 'Most Recent Year', 'value' => fn (Person $person) => $person->most_recent_used_year],
                'most_recent_event' => ['label' => 'Most Recent Event', 'value' => fn (Person $person) => $this->usedEventSpeakers($person->eventSpeakers)->sortByDesc(fn (EventSpeaker $speaker) => $speaker->eventYear?->year ?? 0)->first()?->eventYear?->display_name],
                'events' => ['label' => 'Events', 'value' => fn (Person $person) => $person->eventSpeakers->sortByDesc(fn (EventSpeaker $speaker) => $speaker->eventYear?->year ?? 0)->map(fn (EventSpeaker $speaker) => trim(($speaker->eventYear?->display_name ?? 'N/A').' ('.$this->csvTitle($speaker->status).')'))->join(', ')],
                'preferences' => ['label' => 'Preferences', 'value' => fn (Person $person) => collect([$person->guestSpeakerProfile?->snack_preferences, $person->guestSpeakerProfile?->shirt_size ? 'Shirt: '.$person->guestSpeakerProfile->shirt_size : null])->filter()->join(' | ')],
                'snack_preferences' => ['label' => 'Snack Preferences', 'value' => fn (Person $person) => $person->guestSpeakerProfile?->snack_preferences],
                'shirt_size' => ['label' => 'Shirt Size', 'value' => fn (Person $person) => $person->guestSpeakerProfile?->shirt_size],
                'bio' => ['label' => 'Bio', 'value' => fn (Person $person) => $person->guestSpeakerProfile?->bio],
                'headshot_path' => ['label' => 'Headshot Path', 'value' => fn (Person $person) => $person->guestSpeakerProfile?->headshot_path],
            ],
            'Contact' => [
                'email' => ['label' => 'Email', 'value' => fn (Person $person) => $person->email],
                'phone' => ['label' => 'Personal Phone', 'value' => fn (Person $person) => $person->formatted_phone],
                'mobile_phone' => ['label' => 'Mobile Phone', 'value' => fn (Person $person) => PersonPhone::format($person->getAttribute('mobile_phone'))],
                'home_phone' => ['label' => 'Home Phone', 'value' => fn (Person $person) => PersonPhone::format($person->getAttribute('home_phone'))],
            ],
            'Church' => [
                'home_church' => ['label' => 'Church (City, State)', 'value' => fn (Person $person) => $person->homeChurch?->display_name],
                'church_name' => ['label' => 'Church Name', 'value' => fn (Person $person) => $person->homeChurch?->name],
                'church_phone' => ['label' => 'Church Phone', 'value' => fn (Person $person) => $person->homeChurch?->formatted_phone],
                'church_email' => ['label' => 'Church Email', 'value' => fn (Person $person) => $person->homeChurch?->email],
                'church_address' => ['label' => 'Church Address', 'value' => fn (Person $person) => $this->csvAddress($person->homeChurch?->address_street, $person->homeChurch?->address_city, $person->homeChurch?->address_state, $person->homeChurch?->address_zip)],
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

    protected function guestSpeakerSortableColumns(): array
    {
        return [
            'name' => fn (Builder $query, string $direction) => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction),
            'ministry_role' => fn (Builder $query, string $direction) => $query
                ->leftJoin('ministry_profiles as sort_ministry_profiles', 'sort_ministry_profiles.person_id', '=', 'people.id')
                ->orderBy('sort_ministry_profiles.primary_role', $direction),
            'home_church' => fn (Builder $query, string $direction) => $query
                ->leftJoin('churches as sort_home_churches', 'sort_home_churches.id', '=', 'people.home_church_id')
                ->orderBy('sort_home_churches.name', $direction),
            'gender' => 'gender',
            'pbc_grad_year' => fn (Builder $query, string $direction) => $query
                ->leftJoin('academic_profiles as sort_academic_profiles', 'sort_academic_profiles.person_id', '=', 'people.id')
                ->orderBy('sort_academic_profiles.pbc_grad_year', $direction),
            'event_count' => 'used_event_count',
            'first_year' => 'first_used_year',
            'most_recent_year' => 'most_recent_used_year',
            'email' => 'email',
            'phone' => 'phone',
            'updated_at' => 'updated_at',
        ];
    }

    protected function guestSpeakerSystemViews(): array
    {
        return [
            ['name' => 'All guest speakers', 'url' => route('segments.guest-speakers.index')],
            ['name' => 'Spoke this year', 'url' => route('segments.guest-speakers.index', ['year' => now()->year])],
            ['name' => 'Not used in 2 years', 'url' => route('segments.guest-speakers.index', ['not_spoken_in_last' => '2'])],
            ['name' => 'Not used in 3 years', 'url' => route('segments.guest-speakers.index', ['not_spoken_in_last' => '3'])],
            ['name' => 'One-time speakers', 'url' => route('segments.guest-speakers.index', ['max_used_count' => '1'])],
            ['name' => 'Pending speakers', 'url' => route('segments.guest-speakers.index', ['status' => 'pending'])],
            ['name' => 'Missing contact', 'url' => route('segments.guest-speakers.index', ['missing_contact' => 'yes'])],
        ];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $term = '%'.$filters['search'].'%';

                $query->where(function (Builder $searchQuery) use ($term, $filters) {
                    $searchQuery
                        ->searchNameContact($filters['search'])
                        ->orWhereHas('eventSpeakers.eventYear.event', fn (Builder $eventQuery) => $eventQuery->where('name', 'like', $term));
                });
            })
            ->when($filters['ministry_role'] !== '', fn (Builder $query) => $query->whereHas('ministryProfile', fn (Builder $profileQuery) => $profileQuery->where('primary_role', $filters['ministry_role'])))
            ->when($filters['gender'] !== '', fn (Builder $query) => $query->where('gender', $filters['gender']))
            ->when($filters['pbc_grad_year'] !== '', fn (Builder $query) => $query->whereHas('academicProfile', fn (Builder $profileQuery) => $profileQuery->where('pbc_grad_year', $filters['pbc_grad_year'])))
            ->when($filters['pbc_grad'] === 'yes', fn (Builder $query) => $query->whereHas('academicProfile', fn (Builder $profileQuery) => $profileQuery->whereNotNull('pbc_grad_year')))
            ->when($filters['pbc_grad'] === 'no', fn (Builder $query) => $query->whereDoesntHave('academicProfile', fn (Builder $profileQuery) => $profileQuery->whereNotNull('pbc_grad_year')))
            ->when($filters['home_church_id'] !== '', fn (Builder $query) => $query->where('home_church_id', $filters['home_church_id']))
            ->when($filters['missing_contact'] === 'yes', function (Builder $query) {
                $query
                    ->where(function (Builder $query) {
                        $query->whereNull('email')->orWhere('email', '');
                    })
                    ->where(function (Builder $query) {
                        $query->whereNull('phone')->orWhere('phone', '');
                    });
            })
            ->when($this->hasPresenceFilters($filters), function (Builder $query) use ($filters) {
                $query->whereHas('eventSpeakers', fn (Builder $speakerQuery) => $this->applyEventSpeakerScope($speakerQuery, $filters, $filters['status'] !== '' ? [$filters['status']] : null));
            })
            ->when($filters['not_spoken_in_last'] !== '', function (Builder $query) use ($filters) {
                $query->whereDoesntHave('eventSpeakers', fn (Builder $speakerQuery) => $this->applyEventSpeakerScope($speakerQuery, $filters, self::USED_STATUSES, includeUsageWindow: true));
            })
            ->when($filters['not_spoken_since'] !== '', function (Builder $query) use ($filters) {
                $query->whereDoesntHave('eventSpeakers', fn (Builder $speakerQuery) => $this->applyEventSpeakerScope($speakerQuery, $filters, self::USED_STATUSES, includeUsageWindow: true));
            })
            ->when($filters['max_used_count'] !== '', function (Builder $query) use ($filters) {
                $max = max(0, (int) $filters['max_used_count']);

                $countQuery = EventSpeaker::query()
                    ->selectRaw('count(*)')
                    ->whereColumn('event_speakers.person_id', 'people.id');

                $this->applyEventSpeakerScope($countQuery, $filters, self::USED_STATUSES, includeUsageWindow: true);

                $query->whereRaw('('.$countQuery->toSql().') <= ?', array_merge($countQuery->getBindings(), [$max]));
            });
    }

    protected function withSpeakerMetrics(Builder $query, array $filters): Builder
    {
        $usedCount = EventSpeaker::query()
            ->selectRaw('count(*)')
            ->whereColumn('event_speakers.person_id', 'people.id');
        $this->applyEventSpeakerScope($usedCount, $filters, self::USED_STATUSES, includeUsageWindow: true);

        $mostRecentYear = EventSpeaker::query()
            ->join('event_years', 'event_years.id', '=', 'event_speakers.event_year_id')
            ->selectRaw('max(event_years.year)')
            ->whereColumn('event_speakers.person_id', 'people.id');
        $this->applyEventSpeakerScope($mostRecentYear, $filters, self::USED_STATUSES);

        $firstYear = EventSpeaker::query()
            ->join('event_years', 'event_years.id', '=', 'event_speakers.event_year_id')
            ->selectRaw('min(event_years.year)')
            ->whereColumn('event_speakers.person_id', 'people.id');
        $this->applyEventSpeakerScope($firstYear, $filters, self::USED_STATUSES);

        return $query
            ->select('people.*')
            ->selectSub($usedCount, 'used_event_count')
            ->selectSub($mostRecentYear, 'most_recent_used_year')
            ->selectSub($firstYear, 'first_used_year');
    }

    protected function applyEventSpeakerScope(Builder $query, array $filters, ?array $statuses = null, bool $includeUsageWindow = false): Builder
    {
        $query
            ->when($statuses !== null, fn (Builder $query) => $query->whereIn('event_speakers.status', $statuses))
            ->when($filters['event_id'] !== '', fn (Builder $query) => $query->where('event_speakers.event_id', $filters['event_id']))
            ->when($filters['event_year_id'] !== '', fn (Builder $query) => $query->where('event_speakers.event_year_id', $filters['event_year_id']))
            ->when($filters['year'] !== '', fn (Builder $query) => $query->whereHas('eventYear', fn (Builder $yearQuery) => $yearQuery->where('event_years.year', $filters['year'])));

        if ($includeUsageWindow && $filters['not_spoken_in_last'] !== '') {
            $years = max(1, (int) $filters['not_spoken_in_last']);
            $cutoffYear = now()->year - $years + 1;

            $query->whereHas('eventYear', fn (Builder $yearQuery) => $yearQuery->where('event_years.year', '>=', $cutoffYear));
        }

        if ($includeUsageWindow && $filters['not_spoken_since'] !== '') {
            $query->whereHas('eventYear', fn (Builder $yearQuery) => $yearQuery->where('event_years.year', '>', (int) $filters['not_spoken_since']));
        }

        return $query;
    }

    protected function hasPresenceFilters(array $filters): bool
    {
        return $filters['not_spoken_in_last'] === ''
            && $filters['not_spoken_since'] === ''
            && $filters['max_used_count'] === ''
            && ($filters['event_id'] !== '' || $filters['event_year_id'] !== '' || $filters['year'] !== '' || $filters['status'] !== '');
    }

    protected function notUsedSinceQuery(Builder $query, int $years): Builder
    {
        $filters = array_merge($this->filterDefaults(), ['not_spoken_in_last' => (string) $years]);

        return $query->whereDoesntHave('eventSpeakers', fn (Builder $speakerQuery) => $this->applyEventSpeakerScope($speakerQuery, $filters, self::USED_STATUSES, includeUsageWindow: true));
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

    protected function selectedEvent(array $filters): ?Event
    {
        return $filters['event_id'] !== ''
            ? Event::query()->find((int) $filters['event_id'])
            : null;
    }

    protected function selectedEventYear(array $filters): ?EventYear
    {
        return $filters['event_year_id'] !== ''
            ? EventYear::query()->with('event')->find((int) $filters['event_year_id'])
            : null;
    }

    protected function usedEventSpeakers(Collection $eventSpeakers): Collection
    {
        return $eventSpeakers->filter(fn (EventSpeaker $speaker) => in_array($speaker->status, self::USED_STATUSES, true));
    }
}
