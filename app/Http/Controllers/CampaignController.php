<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\CampaignStage;
use App\Models\EventYear;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\User;
use App\Services\CampaignEnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CampaignController extends Controller
{
    public function index(Request $request): View
    {
        $canViewAll = $request->user()->canAccessSegment(SegmentScope::CAMPAIGNS);
        abort_unless($canViewAll || Campaign::query()->whereHas('callers', fn ($callers) => $callers->whereKey($request->user()->id))->exists(), 403);
        $scopeToCaller = fn ($query) => $query->whereHas(
            'currentAssignment',
            fn ($assignment) => $assignment->where('user_id', $request->user()->id),
        );
        $status = $request->validate([
            'status' => ['nullable', Rule::in([...Campaign::STATUSES, 'all'])],
        ])['status'] ?? null;
        $campaigns = Campaign::query()
            ->when(! $canViewAll, fn ($query) => $query->whereHas('callers', fn ($callers) => $callers->whereKey($request->user()->id)))
            ->with('stages')
            ->withCount([
                'members as active_members_count' => fn ($query) => $query->whereNull('inactive_at')->when(! $canViewAll, $scopeToCaller),
                'members as needs_call_count' => fn ($query) => $query->needsCall()->when(! $canViewAll, $scopeToCaller),
                'members as follow_up_due_count' => fn ($query) => $query
                    ->whereNull('inactive_at')
                    ->whereNull('suppressed_at')
                    ->whereNotNull('next_follow_up_at')
                    ->where('next_follow_up_at', '<=', now())
                    ->when(! $canViewAll, $scopeToCaller),
                'members as unassigned_count' => fn ($query) => $query
                    ->whereNull('inactive_at')
                    ->whereDoesntHave('currentAssignment')
                    ->when(! $canViewAll, $scopeToCaller),
            ])
            ->when($status === null, fn ($query) => $query->where('status', '!=', 'archived'))
            ->when($status !== null && $status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderByRaw("status = 'active' desc")
            ->orderByDesc('created_at')
            ->orderBy('name')
            ->get();

        return view('campaigns.index', [
            'campaigns' => $campaigns,
            'statusFilter' => $status,
        ]);
    }

    public function drawerCreate(Request $request): View
    {
        $this->authorizeCampaignManagement($request);

        return view('campaigns._drawer-create', [
            'campaign' => new Campaign(['status' => 'active']),
            'eventYears' => EventYear::query()->with('event')->orderByDesc('year')->get(),
            'sourceCampaigns' => Campaign::query()->with('stages')->orderByDesc('created_at')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, CampaignEnrollmentService $enrollment): RedirectResponse|Response
    {
        $this->authorizeCampaignManagement($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'purpose' => ['nullable', 'string'],
            'event_year_id' => ['nullable', 'integer', 'exists:event_years,id'],
            'status' => ['required', Rule::in(Campaign::STATUSES)],
            'source_campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'],
            'copy_caller_assignments' => ['nullable', 'boolean', Rule::prohibitedIf(fn () => ! $request->filled('source_campaign_id'))],
            'excluded_stage_ids' => ['nullable', 'array', Rule::prohibitedIf(fn () => ! $request->filled('source_campaign_id'))],
            'excluded_stage_ids.*' => ['integer', 'distinct', 'exists:campaign_stages,id'],
        ]);
        $sourceCampaign = filled($validated['source_campaign_id'] ?? null)
            ? Campaign::query()->with('stages')->findOrFail((int) $validated['source_campaign_id'])
            : null;
        if ($sourceCampaign && $validated['status'] !== 'active') {
            throw ValidationException::withMessages([
                'source_campaign_id' => 'People can only be imported into an active campaign.',
            ]);
        }
        $excludedStageIds = collect($validated['excluded_stage_ids'] ?? [])->map(fn ($id) => (int) $id)->unique();
        if ($sourceCampaign && $excludedStageIds->diff($sourceCampaign->stages->pluck('id'))->isNotEmpty()) {
            throw ValidationException::withMessages([
                'excluded_stage_ids' => 'Every excluded stage must belong to the selected source campaign.',
            ]);
        }
        $copyCallerAssignments = (bool) ($validated['copy_caller_assignments'] ?? false);
        unset($validated['source_campaign_id'], $validated['copy_caller_assignments'], $validated['excluded_stage_ids']);
        $importResult = null;

        $campaign = DB::transaction(function () use ($validated, $request, $sourceCampaign, $copyCallerAssignments, $excludedStageIds, $enrollment, &$importResult) {
            $baseSlug = Str::slug($validated['name']) ?: 'campaign';
            $slug = $baseSlug;
            $suffix = 2;
            while (Campaign::query()->where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$suffix++;
            }

            $campaign = Campaign::create(array_merge($validated, [
                'slug' => $slug,
                'created_by' => $request->user()->id,
            ]));
            foreach (Campaign::DEFAULT_STAGES as $position => $stage) {
                $campaign->stages()->create(array_merge($stage, [
                    'position' => $position + 1,
                    'is_terminal' => $stage['is_terminal'] ?? false,
                ]));
            }

            if ($sourceCampaign) {
                $sourceMembers = CampaignMember::query()
                    ->where('campaign_id', $sourceCampaign->id)
                    ->whereNull('inactive_at')
                    ->when($excludedStageIds->isNotEmpty(), fn ($query) => $query->where(
                        fn ($stages) => $stages->whereNull('current_stage_id')->orWhereNotIn('current_stage_id', $excludedStageIds),
                    ))
                    ->when(
                        $sourceCampaign->stages->whereIn('id', $excludedStageIds)->contains('key', 'do_not_call'),
                        fn ($query) => $query->whereNull('suppressed_at'),
                    );
                $people = Person::query()->whereIn('id', (clone $sourceMembers)->select('person_id'));
                $callersByPersonId = [];
                if ($copyCallerAssignments) {
                    $callers = $sourceCampaign->callers()
                        ->whereNull('users.disabled_at')
                        ->get()
                        ->keyBy('id');
                    $campaign->callers()->attach($callers->keys()->mapWithKeys(fn ($callerId) => [
                        $callerId => ['added_by' => $request->user()->id],
                    ])->all());
                    $callersByPersonId = (clone $sourceMembers)
                        ->with('currentAssignment')
                        ->get(['id', 'person_id'])
                        ->mapWithKeys(function (CampaignMember $member) use ($callers): array {
                            $caller = $callers->get($member->currentAssignment?->user_id);

                            return $caller ? [$member->person_id => $caller] : [];
                        })
                        ->all();
                }
                $initialStage = $campaign->stages()->where('key', 'not_contacted')->firstOrFail();
                $importResult = $enrollment->enroll(
                    $people,
                    $campaign,
                    $initialStage,
                    null,
                    $request->user(),
                    'campaign_import',
                    $callersByPersonId,
                );
            }

            return $campaign;
        });

        $message = $importResult
            ? 'Campaign created. '.$enrollment->status($importResult)
            : 'Campaign created.';

        if ($request->headers->get('HX-Request') === 'true') {
            $request->session()->flash('status', $message);

            return response('', 204)->header('HX-Redirect', route('campaign-members.index', ['campaign_id' => $campaign->id]));
        }

        return redirect()->route('campaign-members.index', ['campaign_id' => $campaign->id])->with('status', $message);
    }

    public function show(Campaign $campaign): RedirectResponse
    {
        $this->authorizeCampaignAccess(request(), $campaign);

        return redirect()->route('campaign-members.index', ['campaign_id' => $campaign->id]);
    }

    public function settings(Request $request, Campaign $campaign): View
    {
        $this->authorizeCampaignManagement($request);
        $campaign->load(['eventYear.event', 'callers']);
        $stages = $campaign->stages()->get()->map(fn (CampaignStage $stage) => $this->stageWithUsage($stage));

        return view('campaigns.settings', [
            'campaign' => $campaign,
            'stages' => $stages,
            'eventYears' => EventYear::query()->with('event')->orderByDesc('year')->get(),
            'activeUsers' => User::query()->whereNull('disabled_at')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->authorizeCampaignManagement($request);
        $wasActive = $campaign->isActive();
        $validated = $request->validate($wasActive ? [
            'name' => ['required', 'string', 'max:255'],
            'purpose' => ['nullable', 'string'],
            'status' => ['required', Rule::in(Campaign::STATUSES)],
            'event_year_id' => ['nullable', 'integer', 'exists:event_years,id'],
            'caller_ids' => ['nullable', 'array'],
            'caller_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ] : [
            'status' => ['required', Rule::in(Campaign::STATUSES)],
        ]);
        if (! $wasActive) {
            $campaign->update($validated);

            return back()->with('status', 'Campaign updated.');
        }

        $callerIds = collect($validated['caller_ids'] ?? [])->map(fn ($id) => (int) $id)->unique();
        unset($validated['caller_ids']);
        $existingCallerIds = $campaign->callers()->pluck('users.id');
        $addedCallerIds = $callerIds->diff($existingCallerIds);
        if (User::query()->whereKey($addedCallerIds)->whereNotNull('disabled_at')->exists()) {
            throw ValidationException::withMessages(['caller_ids' => 'Only active users can be added to a campaign roster.']);
        }
        $removedCallerIds = $existingCallerIds->diff($callerIds);
        if ($removedCallerIds->isNotEmpty() && $campaign->members()
            ->whereHas('currentAssignment', fn ($assignments) => $assignments->whereIn('user_id', $removedCallerIds))
            ->exists()) {
            throw ValidationException::withMessages([
                'caller_ids' => 'Reassign or clear every active assignment for a caller before removing them from this roster.',
            ]);
        }

        DB::transaction(function () use ($campaign, $validated, $callerIds, $request): void {
            $campaign->update($validated);
            $existingIds = $campaign->callers()->pluck('users.id');
            $campaign->callers()->detach($existingIds->diff($callerIds));
            $callerIds->diff($existingIds)->each(fn (int $callerId) => $campaign->callers()->attach($callerId, [
                'added_by' => $request->user()->id,
            ]));
        });

        return back()->with('status', 'Campaign updated.');
    }

    public function drawerCreateStage(Request $request, Campaign $campaign): View
    {
        $this->authorizeCampaignManagement($request);

        return view('campaigns.stages._drawer-create', ['campaign' => $campaign, 'stage' => new CampaignStage]);
    }

    public function storeStage(Request $request, Campaign $campaign): RedirectResponse|View
    {
        $this->authorizeCampaignManagement($request);
        $campaign->ensureActive();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => ['nullable', 'string', 'max:80', Rule::unique('campaign_stages')->where('campaign_id', $campaign->id)],
            'reporting_category' => ['nullable', 'string', 'max:80'],
            'is_terminal' => ['nullable', 'boolean'],
        ]);
        $key = Str::slug(($validated['key'] ?? null) ?: $validated['name'], '_');
        if ($campaign->stages()->where('key', $key)->exists()) {
            return back()->withErrors(['key' => 'That stage key is already used in this campaign.']);
        }
        $stage = $campaign->stages()->create([
            'name' => $validated['name'],
            'key' => $key,
            'reporting_category' => ($validated['reporting_category'] ?? null) ?: null,
            'is_terminal' => (bool) ($validated['is_terminal'] ?? false),
            'position' => ((int) $campaign->stages()->max('position')) + 1,
        ]);

        $this->normalizeStagePositions($campaign);
        $stage = $this->stageWithUsage($stage);

        if ($request->headers->get('HX-Request') === 'true') {
            return view('campaigns.stages._store-response', compact('campaign', 'stage'));
        }

        return back()->with('status', 'Campaign stage added.');
    }

    public function drawerEditStage(Request $request, Campaign $campaign, CampaignStage $campaignStage): View
    {
        $this->authorizeCampaignManagement($request);
        $this->ensureStageBelongsToCampaign($campaign, $campaignStage);

        return view('campaigns.stages._drawer-edit', ['campaign' => $campaign, 'stage' => $this->stageWithUsage($campaignStage)]);
    }

    public function stageRow(Request $request, Campaign $campaign, CampaignStage $campaignStage): View
    {
        $this->authorizeCampaignManagement($request);
        $this->ensureStageBelongsToCampaign($campaign, $campaignStage);

        return view('campaigns.stages._row', ['campaign' => $campaign, 'stage' => $this->stageWithUsage($campaignStage)]);
    }

    public function updateStage(Request $request, Campaign $campaign, CampaignStage $campaignStage): RedirectResponse|View
    {
        $this->authorizeCampaignManagement($request);
        $campaign->ensureActive();
        abort_unless((int) $campaignStage->campaign_id === (int) $campaign->id, 404);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'reporting_category' => ['nullable', 'string', 'max:80'],
            'is_terminal' => ['nullable', 'boolean'],
        ]);
        $campaignStage->update(array_merge($validated, [
            'is_terminal' => (bool) ($validated['is_terminal'] ?? false),
        ]));

        if ($request->headers->get('HX-Request') === 'true') {
            return view('campaigns.stages._update-response', ['campaign' => $campaign, 'stage' => $this->stageWithUsage($campaignStage)]);
        }

        return back()->with('status', 'Campaign stage updated.');
    }

    public function updateStageStatus(Request $request, Campaign $campaign, CampaignStage $campaignStage): RedirectResponse|View
    {
        $this->authorizeCampaignManagement($request);
        $campaign->ensureActive();
        $this->ensureStageBelongsToCampaign($campaign, $campaignStage);
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        if ($campaignStage->key === 'do_not_call' && ! $validated['is_active']) {
            return back()->withErrors(['stage' => 'The Do Not Call stage cannot be deactivated.']);
        }
        $campaignStage->update(['is_active' => $validated['is_active']]);

        return $request->headers->get('HX-Request') === 'true'
            ? $this->stageRow($request, $campaign, $campaignStage)
            : back()->with('status', 'Campaign stage status updated.');
    }

    public function reorderStage(Request $request, Campaign $campaign, CampaignStage $campaignStage): RedirectResponse
    {
        $this->authorizeCampaignManagement($request);
        $campaign->ensureActive();
        $this->ensureStageBelongsToCampaign($campaign, $campaignStage);
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];
        DB::transaction(function () use ($campaign, $campaignStage, $direction): void {
            $this->normalizeStagePositions($campaign);
            $campaignStage->refresh();
            $neighbor = CampaignStage::query()->where('campaign_id', $campaign->id)
                ->where('position', $direction === 'up' ? '<' : '>', $campaignStage->position)
                ->orderBy('position', $direction === 'up' ? 'desc' : 'asc')
                ->first();
            if ($neighbor) {
                $position = $campaignStage->position;
                $campaignStage->update(['position' => $neighbor->position]);
                $neighbor->update(['position' => $position]);
            }
            $this->normalizeStagePositions($campaign);
        });

        return back()->with('status', 'Campaign stages reordered.');
    }

    public function destroyStage(Request $request, Campaign $campaign, CampaignStage $campaignStage): RedirectResponse
    {
        $this->authorizeCampaignManagement($request);
        $campaign->ensureActive();
        $this->ensureStageBelongsToCampaign($campaign, $campaignStage);
        if (in_array($campaignStage->key, collect(Campaign::DEFAULT_STAGES)->pluck('key')->all(), true)) {
            return back()->withErrors(['stage' => 'Default campaign stages cannot be deleted.']);
        }
        if ($campaignStage->members()->exists()
            || DB::table('campaign_stage_events')->where('from_stage_id', $campaignStage->id)->orWhere('to_stage_id', $campaignStage->id)->exists()) {
            return back()->withErrors(['stage' => 'Stages can only be deleted when no members or history reference them.']);
        }
        $campaignStage->delete();
        $this->normalizeStagePositions($campaign);

        return back()->with('status', 'Campaign stage deleted.');
    }

    private function ensureStageBelongsToCampaign(Campaign $campaign, CampaignStage $stage): void
    {
        abort_unless((int) $stage->campaign_id === (int) $campaign->id, 404);
    }

    private function normalizeStagePositions(Campaign $campaign): void
    {
        $campaign->stages()->orderBy('position')->orderBy('id')->get()->each(
            fn (CampaignStage $stage, int $index) => $stage->position === $index + 1 ?: $stage->update(['position' => $index + 1]),
        );
    }

    private function stageWithUsage(CampaignStage $stage): CampaignStage
    {
        $stage->setAttribute('members_count', $stage->members()->count());
        $stage->setAttribute('history_count', DB::table('campaign_stage_events')
            ->where('from_stage_id', $stage->id)->orWhere('to_stage_id', $stage->id)->count());

        return $stage;
    }

    private function canManageCampaigns(User $user): bool
    {
        return $user->canEditSegment(SegmentScope::CAMPAIGNS);
    }

    private function authorizeCampaignManagement(Request $request): void
    {
        abort_unless($this->canManageCampaigns($request->user()), 403);
    }

    private function authorizeCampaignAccess(Request $request, Campaign $campaign): void
    {
        abort_unless($request->user()->canAccessSegment(SegmentScope::CAMPAIGNS) || $campaign->hasCaller($request->user()), 403);
    }
}
