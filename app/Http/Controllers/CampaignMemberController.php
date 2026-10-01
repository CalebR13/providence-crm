<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\Tag;
use App\Models\User;
use App\Services\CampaignEnrollmentService;
use App\Services\CampaignMemberService;
use App\Support\LocalDateTime;
use App\Support\PersonPhone;
use App\Support\PersonTimeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CampaignMemberController extends Controller
{
    private const UNASSIGNED = '__unassigned';

    public function index(Request $request): View
    {
        $user = $request->user()->loadMissing('segmentScopes');
        $resource = 'campaign-members';
        $currentView = $this->resolveCurrentView($request, $resource, ['campaign_id']);
        $filters = $this->resolveCampaignFilters($request, $currentView);
        $campaign = Campaign::query()->with('stages')->findOrFail((int) $filters['campaign_id']);
        $canManage = $this->canManageCampaigns($user);
        $canViewAll = $user->canAccessSegment(SegmentScope::CAMPAIGNS);
        $this->authorizeCampaignAccess($user, $campaign);
        $availableColumns = $this->columns();
        $selectedColumns = $this->resolveColumns($request, $availableColumns, ['name', 'profiles', 'stage', 'stage_age', 'assignee', 'church', 'last_call', 'follow_up', 'phone', 'email'], $currentView);
        $sortableColumns = $this->sortableColumns();
        $sort = $this->resolveSort($request, $sortableColumns, 'follow_up', 'asc', $currentView);
        $perPage = $this->resolvePerPage($request, $currentView);
        $query = $this->applyFilters($this->baseQuery($campaign, $canViewAll ? null : $user), $filters);
        $members = $this->applySort($query, $sort, $sortableColumns)
            ->with(array_merge($this->personProfileRelations(), ['currentStage', 'currentAssignment.user']))
            ->paginate($perPage)
            ->withQueryString();
        $tagOptions = Tag::query()->active()->personScope()->orderBy('name')->get(['id', 'name']);
        $ministryRoleOptions = collect(Person::MINISTRY_ROLE_OPTIONS)->except('member')->all();
        $states = $this->campaignStates($campaign);
        $assignees = $campaign->callers()->whereNull('users.disabled_at')->orderBy('name')->get(['users.id', 'users.name']);
        $stats = $this->metrics($campaign, $canViewAll ? null : $user);
        $tableContext = $this->tableContext($campaign, $filters, $selectedColumns, $sort, $perPage);

        return view('campaign-members.index', [
            'campaign' => $campaign,
            'members' => $members,
            'filters' => $filters,
            'stats' => $stats,
            'resource' => $resource,
            'availableColumns' => $availableColumns,
            'selectedColumns' => $selectedColumns,
            'exportColumns' => $this->exportColumnOptions($this->exportColumns($user)),
            'sortableColumns' => $sortableColumns,
            'sort' => $sort,
            'perPage' => $perPage,
            'perPageOptions' => [50, 100, 200],
            'perPageCookieName' => $this->tablePerPageCookieName($request),
            'preferenceCookieScope' => $this->tablePreferenceCookieScope($request),
            'density' => $this->resolveTableDensity($request, $resource),
            'densityCookieName' => $this->tableDensityCookieName($request, $resource),
            'savedViews' => $this->savedViewsFor($request, $resource),
            'currentView' => $currentView,
            'systemViews' => $this->systemViews($campaign, $request->user()->id),
            'assignees' => $assignees,
            'tagOptions' => $tagOptions,
            'ministryRoleOptions' => $ministryRoleOptions,
            'states' => $states,
            'activeFilters' => $this->activeFilterLabels($filters, $campaign, $tagOptions, $assignees, $ministryRoleOptions),
            'tableContext' => $tableContext,
            'canManage' => $canManage,
        ]);
    }

    public function drawerCreate(Request $request, Campaign $campaign): View
    {
        $this->authorizeCampaignManagement($request->user());

        return view('campaign-members._drawer-create', [
            'campaign' => $campaign->load('stages'),
            'assignees' => $campaign->callers()->whereNull('users.disabled_at')->orderBy('name')->get(['users.id', 'users.name']),
        ]);
    }

    public function store(Request $request, Campaign $campaign, CampaignEnrollmentService $service): RedirectResponse|Response
    {
        $this->authorizeCampaignManagement($request->user());
        $validated = $request->validate([
            'person_id' => ['nullable', 'integer', 'exists:people,id', 'required_without:person_ids'],
            'person_ids' => ['nullable', 'array', 'required_without:person_id'],
            'person_ids.*' => ['nullable', 'integer', 'exists:people,id'],
            'stage_id' => ['nullable', 'integer', 'exists:campaign_stages,id'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $ids = collect($validated['person_ids'] ?? [$validated['person_id'] ?? null])->filter()->map(fn ($id) => (int) $id)->unique();
        abort_if($ids->isEmpty(), 422, 'Select at least one person.');
        $stage = filled($validated['stage_id'] ?? null)
            ? $campaign->stages()->where('is_active', true)->findOrFail((int) $validated['stage_id'])
            : $campaign->stages()->where('is_active', true)->orderBy('position')->firstOrFail();
        $assignee = filled($validated['assignee_id'] ?? null) ? $campaign->callers()->whereNull('users.disabled_at')->findOrFail((int) $validated['assignee_id']) : null;
        $people = Person::query()->visibleToUser($request->user())->whereKey($ids->all());
        abort_unless((clone $people)->count() === $ids->count(), 404);
        $result = $service->enroll($people, $campaign, $stage, $assignee, $request->user());

        if ($request->headers->get('HX-Request') === 'true') {
            return response('', 204)->header('HX-Redirect', route('campaign-members.index', ['campaign_id' => $campaign->id]))->header('X-Status', $service->status($result));
        }

        return back()->with('status', $service->status($result));
    }

    public function storeForPerson(Request $request, Person $person, CampaignEnrollmentService $service): RedirectResponse|Response
    {
        $this->authorizeCampaignManagement($request->user());
        $this->authorizePersonAccess($request, $person);
        $validated = $request->validate([
            'campaign_id' => ['required', 'integer', Rule::exists('campaigns', 'id')->where('status', 'active')],
            'stage_id' => ['required', 'integer', 'exists:campaign_stages,id'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $campaign = Campaign::findOrFail((int) $validated['campaign_id']);
        $stage = $campaign->stages()->where('is_active', true)->findOrFail((int) $validated['stage_id']);
        $assignee = filled($validated['assignee_id'] ?? null) ? $campaign->callers()->whereNull('users.disabled_at')->findOrFail((int) $validated['assignee_id']) : null;
        $result = $service->enroll(Person::query()->whereKey($person->id), $campaign, $stage, $assignee, $request->user());

        if ($request->headers->get('HX-Request') === 'true') {
            return response('', 204)->header('HX-Refresh', 'true');
        }

        return back()->with('status', $service->status($result));
    }

    public function drawer(Request $request, CampaignMember $campaignMember): View
    {
        $this->authorizeMemberView($request->user(), $campaignMember);

        return view('campaign-members._drawer', array_merge(
            $this->drawerData($campaignMember),
            ['tableContext' => $this->tableContextFromRequest($request)],
        ));
    }

    public function destroy(Request $request, CampaignMember $campaignMember, CampaignMemberService $service): RedirectResponse|Response
    {
        $this->authorizeCampaignManagement($request->user());
        $campaignId = $campaignMember->campaign_id;
        $tableContext = $this->tableContextFromRequest($request);
        if (! filled($tableContext['campaign_id'] ?? null)) {
            $tableContext['campaign_id'] = $campaignId;
        }
        $redirectUrl = route('campaign-members.index', $tableContext);
        $status = 'Campaign member removed.';
        $service->deleteMember($campaignMember);

        if ($request->headers->get('HX-Request') === 'true') {
            return response('', 204)->header('HX-Trigger', $this->campaignMemberChangedEvent($campaignMember->id, $status, true));
        }

        return redirect()->to($redirectUrl)->with('status', $status);
    }

    public function activityModal(Request $request, CampaignMember $campaignMember): View
    {
        $this->authorizeMemberWork($request->user(), $campaignMember);
        $campaignMember->load(['campaign.stages', 'person.homeChurch', 'currentStage']);

        return view('campaign-members._activity-modal', $this->activityModalData(
            $campaignMember,
            $this->tableContextFromRequest($request),
        ));
    }

    public function storeActivity(Request $request, CampaignMember $campaignMember, CampaignMemberService $service): RedirectResponse|Response
    {
        $this->authorizeMemberWork($request->user(), $campaignMember);
        $canManage = $this->canManageCampaigns($request->user());
        try {
            $validated = $request->validate([
                'type' => ['required', 'string', Rule::exists('activity_types', 'slug')->where('status', ActivityType::STATUS_ACTIVE)],
                'title' => ['nullable', 'string', 'max:255'],
                'occurred_at' => ['required', 'date'],
                'follow_up_at' => ['nullable', 'date'],
                'stage_id' => ['nullable', 'integer', 'exists:campaign_stages,id'],
                'body' => ['nullable', 'string'],
            ]);
            $stage = filled($validated['stage_id'] ?? null)
                ? $campaignMember->campaign->stages()->where('is_active', true)->findOrFail((int) $validated['stage_id'])
                : null;
            if (! $canManage && $stage?->key === 'do_not_call') {
                abort(403);
            }
            if (! $canManage && $campaignMember->isSuppressed() && $stage) {
                abort(403);
            }
            $service->recordActivity(
                $campaignMember,
                $validated['type'],
                $validated['title'] ?? null,
                LocalDateTime::fromInput($validated['occurred_at']),
                filled($validated['follow_up_at'] ?? null) ? LocalDateTime::fromInput($validated['follow_up_at']) : null,
                $validated['body'] ?? null,
                $stage,
                $request->user(),
            );
        } catch (ValidationException $exception) {
            if ($request->headers->get('HX-Request') === 'true') {
                $request->flash();
                $campaignMember->load(['campaign.stages', 'person.homeChurch', 'currentStage']);

                return response(view('campaign-members._activity-modal', array_merge(
                    $this->activityModalData($campaignMember, $this->tableContextFromRequest($request)),
                    ['errors' => (new ViewErrorBag)->put('default', $exception->validator->errors())],
                )), 422);
            }

            throw $exception;
        }

        if ($request->headers->get('HX-Request') === 'true') {
            return $this->drawerMutationResponse($request, $campaignMember, 'Campaign activity recorded.');
        }

        return back()->with('status', 'Campaign activity recorded.');
    }

    public function updateStage(Request $request, CampaignMember $campaignMember, CampaignMemberService $service): RedirectResponse|Response
    {
        $this->authorizeMemberWork($request->user(), $campaignMember);
        $stage = $campaignMember->campaign->stages()->where('is_active', true)->findOrFail($request->validate([
            'stage_id' => ['required', 'integer', 'exists:campaign_stages,id'],
        ])['stage_id']);
        abort_if(! $this->canManageCampaigns($request->user()) && $stage->key === 'do_not_call', 403);
        $service->changeStage($campaignMember, $stage, $request->user());

        if ($request->headers->get('HX-Request') === 'true') {
            return $this->drawerMutationResponse($request, $campaignMember, 'Campaign stage updated.');
        }

        return back()->with('status', 'Campaign stage updated.');
    }

    public function updateCaller(Request $request, CampaignMember $campaignMember, CampaignMemberService $service): RedirectResponse|Response
    {
        $this->authorizeCampaignManagement($request->user());
        $validated = $request->validate(['assignee_id' => ['nullable', 'integer', 'exists:users,id']]);
        $assignee = filled($validated['assignee_id'] ?? null)
            ? $campaignMember->campaign->callers()->whereNull('users.disabled_at')->findOrFail((int) $validated['assignee_id'])
            : null;
        $service->assign($campaignMember, $assignee, $request->user());

        if ($request->headers->get('HX-Request') === 'true') {
            return $this->drawerMutationResponse($request, $campaignMember, 'Campaign caller updated.');
        }

        return back()->with('status', 'Campaign caller updated.');
    }

    private function drawerData(CampaignMember $campaignMember): array
    {
        $viewer = auth()->user()?->loadMissing('segmentScopes');
        $campaignMember->load([
            'campaign.stages', 'person.homeChurch.seniorPastor', 'person.spouse', 'person.personRoles',
            'person.recruitingProfile.recruiter', 'person.academicProfile', 'person.ministryProfile',
            'person.guestSpeakerProfile', 'person.tags', 'currentStage',
            'currentAssignment.user', 'stageEvents.fromStage', 'stageEvents.toStage',
            'stageEvents.creator', 'assignmentEvents.fromUser', 'assignmentEvents.toUser',
            'assignmentEvents.creator', 'suppressionEvents.creator', 'notes.creator',
        ]);
        $activities = Activity::query()
            ->whereHas('targets', fn (Builder $query) => $query->where('target_type', CampaignMember::class)->where('target_id', $campaignMember->id))
            ->with('creator')
            ->latest('occurred_at')
            ->limit(20)
            ->get();
        $timelineItems = app(PersonTimeline::class)->itemsFor($campaignMember->person, $viewer);

        return [
            'member' => $campaignMember,
            'viewer' => $viewer,
            'activities' => $activities,
            'recentActivityItems' => $timelineItems
                ->whereIn('type', ['activity', 'event_status', 'speaker'])
                ->reject(fn (array $item) => $item['type'] === 'activity' && $activities->contains('id', $item['id']))
                ->take(6)
                ->values(),
            'noteItems' => $timelineItems->where('type', 'note')->take(4)->values(),
            'assignees' => $campaignMember->campaign->callers()->whereNull('users.disabled_at')->orderBy('name')->get(['users.id', 'users.name']),
            'canManage' => $viewer && $this->canManageCampaigns($viewer),
        ];
    }

    private function activityModalData(CampaignMember $campaignMember, array $tableContext = []): array
    {
        return [
            'member' => $campaignMember,
            'types' => ActivityType::options(),
            'groupedTypes' => ActivityType::groupedOptions(),
            'tableContext' => $tableContext,
            'canSuppress' => auth()->user() && $this->canManageCampaigns(auth()->user()),
        ];
    }

    public function noteModal(Request $request, CampaignMember $campaignMember): View
    {
        $this->authorizeMemberWork($request->user(), $campaignMember);
        $campaignMember->load(['campaign', 'person']);

        return view('campaign-members._note-modal', ['member' => $campaignMember]);
    }

    public function storeNote(Request $request, CampaignMember $campaignMember): RedirectResponse|View
    {
        $this->authorizeMemberWork($request->user(), $campaignMember);
        $campaignMember->campaign()->firstOrFail()->ensureActive();
        $validated = $request->validate(['body' => ['required', 'string']]);
        $campaignMember->notes()->create([
            'body' => $validated['body'],
            'format' => 'markdown',
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        if ($request->headers->get('HX-Request') === 'true') {
            return view('campaign-members._drawer', $this->drawerData($campaignMember));
        }

        return back()->with('status', 'Campaign note added.');
    }

    public function suppress(Request $request, CampaignMember $campaignMember, CampaignMemberService $service): RedirectResponse|Response
    {
        $this->authorizeCampaignManagement($request->user());
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $service->suppress($campaignMember, $validated['reason'], $request->user());

        if ($request->headers->get('HX-Request') === 'true') {
            return $this->drawerMutationResponse($request, $campaignMember, 'Campaign member suppressed from calls.');
        }

        return back()->with('status', 'Campaign member suppressed from calls.');
    }

    public function unsuppress(Request $request, CampaignMember $campaignMember, CampaignMemberService $service): RedirectResponse|Response
    {
        $this->authorizeCampaignManagement($request->user());
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $service->unsuppress($campaignMember, $validated['reason'] ?? null, $request->user());

        if ($request->headers->get('HX-Request') === 'true') {
            return $this->drawerMutationResponse($request, $campaignMember, 'Campaign member suppression removed.');
        }

        return back()->with('status', 'Campaign member suppression removed.');
    }

    public function bulkAssign(Request $request, CampaignMemberService $service): RedirectResponse
    {
        $this->authorizeCampaignManagement($request->user());
        $validated = $request->validate([
            'campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'bulk_recruiter_id' => ['nullable', 'integer'],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'],
            'exclude_ids.*' => ['integer'],
        ]);
        $filters = $this->resolveCampaignFilters($request);
        $campaign = Campaign::findOrFail((int) $filters['campaign_id']);
        $assignee = filled($validated['bulk_recruiter_id'] ?? null)
            ? $campaign->callers()->whereNull('users.disabled_at')->findOrFail((int) $validated['bulk_recruiter_id'])
            : null;
        $members = $this->selectedMembers($request, $campaign, $filters, $validated['selection_mode']);
        $members->each(fn (CampaignMember $member) => $service->assign($member, $assignee, $request->user(), 'bulk'));

        return back()->with('status', ($assignee ? 'Caller assigned' : 'Assignment cleared').' for '.number_format($members->count()).' campaign members.');
    }

    public function bulkStage(Request $request, CampaignMemberService $service): RedirectResponse
    {
        $this->authorizeCampaignManagement($request->user());
        $validated = $request->validate([
            'campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'bulk_stage' => ['required', 'integer', 'exists:campaign_stages,id'],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'],
            'exclude_ids.*' => ['integer'],
        ]);
        $filters = $this->resolveCampaignFilters($request);
        $campaign = Campaign::findOrFail((int) $filters['campaign_id']);
        $stage = $campaign->stages()->findOrFail((int) $validated['bulk_stage']);
        $members = $this->selectedMembers($request, $campaign, $filters, $validated['selection_mode']);
        if ($stage->key !== 'do_not_call' && $members->contains(fn (CampaignMember $member) => $member->suppressed_at !== null)) {
            return back()->withErrors(['stage_id' => 'Suppressed campaign members must remain in the Do Not Call stage. No stages were changed.']);
        }
        $members->each(fn (CampaignMember $member) => $service->changeStage($member, $stage, $request->user(), 'bulk'));

        return back()->with('status', 'Changed stage for '.number_format($members->count()).' campaign members.');
    }

    public function bulkRemove(Request $request, CampaignMemberService $service): RedirectResponse
    {
        $this->authorizeCampaignManagement($request->user());
        $validated = $request->validate([
            'campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'],
            'exclude_ids.*' => ['integer'],
        ]);
        $filters = $this->resolveCampaignFilters($request);
        $campaign = Campaign::findOrFail((int) $validated['campaign_id']);
        $filters['campaign_id'] = (string) $campaign->id;
        $members = $this->selectedMembers($request, $campaign, $filters, $validated['selection_mode']);
        $removed = $service->deleteMembers($members);

        return back()->with('status', 'Removed '.number_format($removed).' campaign members.');
    }

    public function bulkEmails(Request $request)
    {
        $filters = $this->resolveCampaignFilters($request);
        $campaign = Campaign::findOrFail((int) $filters['campaign_id']);
        $this->authorizeCampaignAccess($request->user(), $campaign);
        $canViewAll = $request->user()->canAccessSegment(SegmentScope::CAMPAIGNS);
        $excluded = collect($request->input('exclude_ids', []))->map(fn ($id) => (int) $id)->filter();
        $emails = $this->applyFilters($this->baseQuery($campaign, $canViewAll ? null : $request->user()), $filters)
            ->when($excluded->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excluded))
            ->join('people', 'people.id', '=', 'campaign_members.person_id')
            ->whereNotNull('people.email')->where('people.email', '!=', '')
            ->orderBy('people.email')->pluck('people.email')->unique()->values();

        return response()->json(['count' => $emails->count(), 'emails' => $emails]);
    }

    public function bulkExport(Request $request)
    {
        $user = $request->user()->loadMissing('segmentScopes');
        $filters = $this->resolveCampaignFilters($request);
        $campaign = Campaign::findOrFail((int) $filters['campaign_id']);
        $this->authorizeCampaignAccess($user, $campaign);
        $canViewAll = $user->canAccessSegment(SegmentScope::CAMPAIGNS);
        $validated = $request->validate([
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'ids' => ['nullable', 'array'], 'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'], 'exclude_ids.*' => ['integer'],
        ]);
        $query = $this->baseQuery($campaign, $canViewAll ? null : $user)->with(array_merge($this->personProfileRelations(), ['currentStage', 'currentAssignment.user', 'externalReferences']));
        if ($validated['selection_mode'] === 'all') {
            $query = $this->applyFilters($query, $filters);
            $excluded = collect($validated['exclude_ids'] ?? [])->map(fn ($id) => (int) $id)->filter();
            $query->when($excluded->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excluded));
        } else {
            $query->whereKey(collect($validated['ids'] ?? [])->map(fn ($id) => (int) $id)->filter());
        }
        $columns = $this->resolveExportColumns($request, $this->exportColumns($user), ['name', 'profiles', 'stage', 'assignee', 'church', 'phone', 'email', 'last_call', 'follow_up', 'suppressed']);

        return $this->streamCsvExport($query, $columns, $campaign->slug.'-campaign-'.now()->format('Y-m-d-His').'.csv', fn (Builder $query) => $query->orderBy('id'));
    }

    private function baseQuery(Campaign $campaign, ?User $assignedCaller = null): Builder
    {
        return CampaignMember::query()
            ->where('campaign_members.campaign_id', $campaign->id)
            ->whereNull('campaign_members.inactive_at')
            ->when($assignedCaller, fn (Builder $query) => $query->whereHas(
                'currentAssignment',
                fn (Builder $assignment) => $assignment->where('user_id', $assignedCaller->id),
            ));
    }

    private function resolveCampaignFilters(Request $request, mixed $view = null): array
    {
        $filters = $this->resolveFilters($request, [
            'campaign_id' => '', 'search' => '', 'stage_ids' => [], 'assignee_ids' => [],
            'tag_ids' => [], 'ministry_role' => [], 'states' => [],
            'callability' => '', 'call_status' => '', 'follow_up' => '', 'has_phone' => '', 'queue' => '',
        ], $view);
        $filters['campaign_id'] = (string) ((int) $filters['campaign_id']);
        $filters['stage_ids'] = collect($filters['stage_ids'])->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        $includeUnassigned = collect($filters['assignee_ids'])->contains(self::UNASSIGNED);
        $filters['assignee_ids'] = collect($filters['assignee_ids'])->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($includeUnassigned) {
            $filters['assignee_ids'][] = self::UNASSIGNED;
        }
        $filters['tag_ids'] = collect($filters['tag_ids'])->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        $filters['ministry_role'] = collect(is_array($filters['ministry_role']) ? $filters['ministry_role'] : [$filters['ministry_role']])
            ->filter(fn ($role) => is_string($role) && $role !== 'member' && array_key_exists($role, Person::MINISTRY_ROLE_OPTIONS))
            ->unique()->values()->all();
        $filters['states'] = collect(is_array($filters['states']) ? $filters['states'] : [$filters['states']])
            ->map(fn ($state) => strtoupper(trim((string) $state)))
            ->filter(fn ($state) => preg_match('/^[A-Z]{2}$/', $state) === 1)
            ->unique()->values()->all();
        $filters['callability'] = in_array($filters['callability'], ['callable', 'suppressed'], true) ? $filters['callability'] : '';
        $filters['call_status'] = in_array($filters['call_status'], ['never', 'called'], true) ? $filters['call_status'] : '';
        $filters['follow_up'] = in_array($filters['follow_up'], ['due', 'upcoming', 'none'], true) ? $filters['follow_up'] : '';
        $filters['has_phone'] = in_array($filters['has_phone'], ['yes', 'no'], true) ? $filters['has_phone'] : '';
        $filters['queue'] = $filters['queue'] === 'needs_call' ? 'needs_call' : '';

        return $filters;
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        $assigneeIds = collect($filters['assignee_ids'])->reject(fn ($id) => $id === self::UNASSIGNED)->all();
        $includeUnassigned = in_array(self::UNASSIGNED, $filters['assignee_ids'], true);

        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->whereHas('person', fn (Builder $personQuery) => $personQuery->searchNameContact($filters['search'])))
            ->when($filters['stage_ids'] !== [], fn (Builder $query) => $query->whereIn('current_stage_id', $filters['stage_ids']))
            ->when($filters['tag_ids'] !== [], fn (Builder $query) => $query->whereHas('person.tags', fn (Builder $tags) => $tags->active()->personScope()->whereIn('tags.id', $filters['tag_ids'])))
            ->when($filters['ministry_role'] !== [], fn (Builder $query) => $query->whereHas('person.ministryProfile', fn (Builder $profile) => $profile->whereIn('primary_role', $filters['ministry_role'])))
            ->when($filters['states'] !== [], fn (Builder $query) => $query->whereHas('person.homeChurch', fn (Builder $church) => $church->whereIn('address_state', $filters['states'])))
            ->when($assigneeIds !== [] || $includeUnassigned, function (Builder $query) use ($assigneeIds, $includeUnassigned) {
                $query->where(function (Builder $query) use ($assigneeIds, $includeUnassigned) {
                    if ($assigneeIds !== []) {
                        $query->whereHas('currentAssignment', fn (Builder $assignment) => $assignment->whereIn('user_id', $assigneeIds));
                    }
                    if ($includeUnassigned) {
                        $assigneeIds === [] ? $query->whereDoesntHave('currentAssignment') : $query->orWhereDoesntHave('currentAssignment');
                    }
                });
            })
            ->when($filters['callability'] === 'callable', fn (Builder $query) => $query->whereNull('suppressed_at'))
            ->when($filters['callability'] === 'suppressed', fn (Builder $query) => $query->whereNotNull('suppressed_at'))
            ->when($filters['call_status'] === 'never', fn (Builder $query) => $query->whereNull('last_called_at'))
            ->when($filters['call_status'] === 'called', fn (Builder $query) => $query->whereNotNull('last_called_at'))
            ->when($filters['follow_up'] === 'due', fn (Builder $query) => $query->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now()))
            ->when($filters['follow_up'] === 'upcoming', fn (Builder $query) => $query->where('next_follow_up_at', '>', now()))
            ->when($filters['follow_up'] === 'none', fn (Builder $query) => $query->whereNull('next_follow_up_at'))
            ->when($filters['has_phone'] === 'yes', fn (Builder $query) => $query->whereHas('person', fn (Builder $person) => $person->whereNotNull('phone')->where('phone', '!=', '')))
            ->when($filters['has_phone'] === 'no', fn (Builder $query) => $query->whereHas('person', fn (Builder $person) => $person->whereNull('phone')->orWhere('phone', '')))
            ->when($filters['queue'] === 'needs_call', fn (Builder $query) => $query
                ->whereNull('suppressed_at')
                ->whereHas('person', fn (Builder $person) => $person->whereNotNull('phone')->where('phone', '!=', ''))
                ->whereHas('currentStage', fn (Builder $stage) => $stage->where('is_terminal', false))
                ->where(fn (Builder $query) => $query->whereNull('last_called_at')->orWhere(fn (Builder $due) => $due->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now()))));
    }

    private function selectedMembers(Request $request, Campaign $campaign, array $filters, string $mode): Collection
    {
        $query = $this->baseQuery($campaign);
        if ($mode === 'all') {
            $this->applyFilters($query, $filters);
            $excluded = collect($request->input('exclude_ids', []))->map(fn ($id) => (int) $id)->filter();
            $query->when($excluded->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excluded));
        } else {
            $ids = collect($request->input('ids', []))->map(fn ($id) => (int) $id)->filter();
            if ($ids->isEmpty()) {
                abort(422, 'Select at least one campaign member.');
            }
            $query->whereKey($ids);
        }

        return $query->get();
    }

    private function tableContext(Campaign $campaign, array $filters, array $selectedColumns, array $sort, int $perPage): array
    {
        return [
            'campaign_id' => $campaign->id,
            'search' => $filters['search'],
            'stage_ids' => $filters['stage_ids'],
            'assignee_ids' => $filters['assignee_ids'],
            'tag_ids' => $filters['tag_ids'],
            'ministry_role' => $filters['ministry_role'],
            'states' => $filters['states'],
            'callability' => $filters['callability'],
            'call_status' => $filters['call_status'],
            'follow_up' => $filters['follow_up'],
            'has_phone' => $filters['has_phone'],
            'queue' => $filters['queue'],
            'columns' => $selectedColumns,
            'sort' => $sort['column'],
            'direction' => $sort['direction'],
            'per_page' => $perPage,
        ];
    }

    private function tableContextFromRequest(Request $request): array
    {
        return collect($request->query())->only([
            'campaign_id', 'search', 'stage_ids', 'assignee_ids', 'tag_ids', 'ministry_role', 'states',
            'callability', 'call_status', 'follow_up', 'has_phone', 'queue', 'columns', 'sort', 'direction', 'per_page',
        ])->all();
    }

    private function drawerMutationResponse(Request $request, CampaignMember $campaignMember, string $status): Response
    {
        $tableContext = $this->tableContextFromRequest($request);
        if (! filled($tableContext['campaign_id'] ?? null)) {
            $tableContext['campaign_id'] = $campaignMember->campaign_id;
        }

        return response(view('campaign-members._drawer', array_merge(
            $this->drawerData($campaignMember->refresh()),
            ['tableContext' => $tableContext],
        )))
            ->header('HX-Retarget', '#record-drawer')
            ->header('HX-Reswap', 'innerHTML')
            ->header('HX-Trigger', $this->campaignMemberChangedEvent($campaignMember->id, $status));
    }

    private function campaignMemberChangedEvent(int $memberId, string $message, bool $removed = false): string
    {
        return json_encode([
            'campaign-members-changed' => [
                'memberId' => $memberId,
                'message' => $message,
                'removed' => $removed,
            ],
        ]);
    }

    private function metrics(Campaign $campaign, ?User $assignedCaller = null): array
    {
        $total = $campaign->members()->active()
            ->when($assignedCaller, fn (Builder $query) => $query->whereHas('currentAssignment', fn (Builder $assignment) => $assignment->where('user_id', $assignedCaller->id)))
            ->count();
        $assignedToMe = $campaign->members()->active()
            ->whereHas('currentAssignment', fn (Builder $query) => $query->where('user_id', auth()->id()))
            ->count();
        $assignedNeedsCall = $campaign->members()->needsCall()
            ->whereHas('currentAssignment', fn (Builder $query) => $query->where('user_id', auth()->id()))
            ->count();

        return ['total' => $total, 'assigned_to_me' => $assignedToMe, 'assigned_needs_call' => $assignedNeedsCall];
    }

    private function columns(): array
    {
        return ['name' => 'Name', 'profiles' => 'Profiles', 'stage' => 'Stage', 'stage_age' => 'Time in stage', 'assignee' => 'Caller', 'church' => 'Church', 'last_call' => 'Last call', 'follow_up' => 'Follow-up', 'phone' => 'Phone', 'email' => 'Email', 'source' => 'Source'];
    }

    private function sortableColumns(): array
    {
        return [
            'name' => fn (Builder $query, string $direction) => $query->join('people as sort_people', 'sort_people.id', '=', 'campaign_members.person_id')->select('campaign_members.*')->orderBy('sort_people.last_name', $direction)->orderBy('sort_people.first_name', $direction),
            'stage' => fn (Builder $query, string $direction) => $query->leftJoin('campaign_stages as sort_stages', 'sort_stages.id', '=', 'campaign_members.current_stage_id')->select('campaign_members.*')->orderBy('sort_stages.position', $direction),
            'assignee' => fn (Builder $query, string $direction) => $query
                ->leftJoin('campaign_assignments as sort_assignments', function ($join) {
                    $join->on('sort_assignments.campaign_member_id', '=', 'campaign_members.id')
                        ->whereNull('sort_assignments.ended_at')
                        ->where('sort_assignments.role', 'caller');
                })
                ->leftJoin('users as sort_callers', 'sort_callers.id', '=', 'sort_assignments.user_id')
                ->select('campaign_members.*')
                ->orderBy('sort_callers.name', $direction),
            'church' => fn (Builder $query, string $direction) => $query
                ->leftJoin('people as sort_people', 'sort_people.id', '=', 'campaign_members.person_id')
                ->leftJoin('churches as sort_churches', 'sort_churches.id', '=', 'sort_people.home_church_id')
                ->select('campaign_members.*')
                ->orderBy('sort_churches.name', $direction),
            'stage_age' => 'current_stage_entered_at', 'last_call' => 'last_called_at', 'follow_up' => 'next_follow_up_at', 'source' => 'source', 'created_at' => 'created_at',
        ];
    }

    private function exportColumns(User $user): array
    {
        return ['Campaign' => [
            'name' => ['label' => 'Name', 'value' => fn (CampaignMember $member) => $member->person->full_name],
            'profiles' => ['label' => 'Profiles', 'value' => fn (CampaignMember $member) => collect($member->person->profileSummaries($user))->map(fn (array $summary) => trim($summary['label'].(! empty($summary['detail']) ? ': '.$summary['detail'] : '')))->join(', ')],
            'stage' => ['label' => 'Stage', 'value' => fn (CampaignMember $member) => $member->currentStage?->name],
            'assignee' => ['label' => 'Caller', 'value' => fn (CampaignMember $member) => $member->currentAssignment?->user?->name],
            'church' => ['label' => 'Church', 'value' => fn (CampaignMember $member) => $member->person->homeChurch?->display_name],
            'phone' => ['label' => 'Phone', 'value' => fn (CampaignMember $member) => $member->person->formatted_phone],
            'mobile_phone' => ['label' => 'Mobile Phone', 'value' => fn (CampaignMember $member) => PersonPhone::format($member->person->getAttribute('mobile_phone'))],
            'home_phone' => ['label' => 'Home Phone', 'value' => fn (CampaignMember $member) => PersonPhone::format($member->person->getAttribute('home_phone'))],
            'email' => ['label' => 'Email', 'value' => fn (CampaignMember $member) => $member->person->email],
            'last_call' => ['label' => 'Last Call', 'value' => fn (CampaignMember $member) => $member->last_called_at],
            'follow_up' => ['label' => 'Follow-up', 'value' => fn (CampaignMember $member) => $member->next_follow_up_at],
            'suppressed' => ['label' => 'Do Not Call', 'value' => fn (CampaignMember $member) => $member->isSuppressed()],
            'source' => ['label' => 'Source', 'value' => fn (CampaignMember $member) => $member->source],
            'alumni_year' => ['label' => 'Alumni Year', 'value' => fn (CampaignMember $member) => data_get($member->context, 'alumni_year')],
            'prior_attendance' => ['label' => 'Prior Attendance', 'value' => fn (CampaignMember $member) => data_get($member->context, 'prior_attendance')],
        ]];
    }

    private function systemViews(Campaign $campaign, int $userId): array
    {
        return [
            ['name' => 'All members', 'url' => route('campaign-members.index', ['campaign_id' => $campaign->id])],
            ['name' => 'Needs call', 'url' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'queue' => 'needs_call', 'sort' => 'follow_up', 'direction' => 'asc'])],
            ['name' => 'My needs call', 'url' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [$userId], 'queue' => 'needs_call', 'sort' => 'follow_up', 'direction' => 'asc'])],
            ['name' => 'Follow-up due', 'url' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'follow_up' => 'due', 'callability' => 'callable'])],
            ['name' => 'Never called', 'url' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'call_status' => 'never', 'callability' => 'callable'])],
            ['name' => 'Unassigned', 'url' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [self::UNASSIGNED]])],
        ];
    }

    private function activeFilterLabels(array $filters, Campaign $campaign, Collection $tagOptions, Collection $assignees, array $ministryRoleOptions): Collection
    {
        return collect([
            $filters['search'] ? 'Search: '.$filters['search'] : null,
            $filters['stage_ids'] ? 'Stages: '.$campaign->stages->whereIn('id', $filters['stage_ids'])->pluck('name')->join(', ') : null,
            $filters['assignee_ids'] ? 'Callers: '.collect($filters['assignee_ids'])->map(fn ($id) => $id === self::UNASSIGNED ? 'Unassigned' : $assignees->firstWhere('id', $id)?->name)->filter()->join(', ') : null,
            $filters['tag_ids'] ? 'Tags: '.$tagOptions->whereIn('id', $filters['tag_ids'])->pluck('name')->join(', ') : null,
            $filters['ministry_role'] ? 'Role: '.collect($filters['ministry_role'])->map(fn ($role) => $ministryRoleOptions[$role] ?? $role)->join(', ') : null,
            $filters['states'] ? 'State: '.collect($filters['states'])->join(', ') : null,
            $filters['callability'] ? str($filters['callability'])->headline()->toString() : null,
            $filters['call_status'] === 'never' ? 'Never called' : null,
            $filters['call_status'] === 'called' ? 'Called' : null,
            $filters['follow_up'] ? 'Follow-up: '.str($filters['follow_up'])->headline() : null,
            $filters['has_phone'] ? ($filters['has_phone'] === 'yes' ? 'Has phone' : 'Missing phone') : null,
            $filters['queue'] === 'needs_call' ? 'Needs call' : null,
        ])->filter()->values();
    }

    private function campaignStates(Campaign $campaign): Collection
    {
        return DB::table('churches')
            ->join('people', 'people.home_church_id', '=', 'churches.id')
            ->join('campaign_members', 'campaign_members.person_id', '=', 'people.id')
            ->where('campaign_members.campaign_id', $campaign->id)
            ->whereNull('campaign_members.inactive_at')
            ->whereNotNull('churches.address_state')
            ->where('churches.address_state', '!=', '')
            ->distinct()->orderBy('churches.address_state')->pluck('churches.address_state');
    }

    private function personProfileRelations(): array
    {
        return [
            'person' => fn ($query) => $query->with([
                'homeChurch', 'recruitingProfile', 'academicProfile', 'ministryProfile', 'guestSpeakerProfile',
            ])->withCount([
                'eventSpeakers as used_speaker_event_count' => fn (Builder $query) => $query->whereIn('status', ['confirmed', 'pending']),
            ]),
        ];
    }

    private function canManageCampaigns(User $user): bool
    {
        return $user->canEditSegment(SegmentScope::CAMPAIGNS);
    }

    private function authorizeCampaignManagement(User $user): void
    {
        abort_unless($this->canManageCampaigns($user), 403);
    }

    private function authorizeCampaignAccess(User $user, Campaign $campaign): void
    {
        abort_unless($user->canAccessSegment(SegmentScope::CAMPAIGNS) || $campaign->hasCaller($user), 403);
    }

    private function authorizeMemberView(User $user, CampaignMember $member): void
    {
        abort_unless($user->canAccessSegment(SegmentScope::CAMPAIGNS) || ($member->campaign->hasCaller($user) && $member->isAssignedTo($user)), 403);
    }

    private function authorizeMemberWork(User $user, CampaignMember $member): void
    {
        abort_unless($this->canManageCampaigns($user) || ($member->campaign->hasCaller($user) && $member->isAssignedTo($user)), 403);
    }
}
