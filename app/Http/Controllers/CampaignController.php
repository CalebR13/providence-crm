<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignStage;
use App\Models\EventYear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CampaignController extends Controller
{
    public function index(Request $request): View
    {
        $campaigns = Campaign::query()
            ->with(['eventYear.event', 'stages'])
            ->withCount([
                'members as active_members_count' => fn ($query) => $query->whereNull('inactive_at'),
                'members as callable_members_count' => fn ($query) => $query->whereNull('inactive_at')->whereNull('suppressed_at'),
            ])
            ->orderByRaw("status = 'active' desc")
            ->orderByDesc('starts_on')
            ->orderBy('name')
            ->get();

        return view('campaigns.index', [
            'campaigns' => $campaigns,
            'eventYears' => EventYear::query()->with('event')->orderByDesc('year')->get(),
        ]);
    }

    public function drawerCreate(Request $request): View
    {
        abort_unless($request->user()->isSystemAdmin(), 403);

        return view('campaigns._drawer-create', [
            'campaign' => new Campaign(['type' => 'outreach', 'status' => 'active']),
            'eventYears' => EventYear::query()->with('event')->orderByDesc('year')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse|Response
    {
        abort_unless($request->user()->isSystemAdmin(), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:80'],
            'purpose' => ['nullable', 'string'],
            'event_year_id' => ['nullable', 'integer', 'exists:event_years,id'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'status' => ['required', Rule::in(Campaign::STATUSES)],
        ]);

        $campaign = DB::transaction(function () use ($validated, $request) {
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

            return $campaign;
        });

        if ($request->headers->get('HX-Request') === 'true') {
            return response('', 204)->header('HX-Redirect', route('campaigns.show', $campaign));
        }

        return redirect()->route('campaigns.show', $campaign)->with('status', 'Campaign created.');
    }

    public function show(Campaign $campaign): View
    {
        $campaign->load(['eventYear.event', 'stages']);
        $active = $campaign->members()->active();
        $callable = fn ($query) => $query
            ->whereNull('suppressed_at');
        $needsCall = fn ($query) => $callable($query)
            ->whereHas('person', fn (Builder $people) => $people->whereNotNull('phone')->where('phone', '!=', ''))
            ->whereHas('currentStage', fn (Builder $stages) => $stages->where('is_terminal', false))
            ->where(function (Builder $query): void {
                $query->whereNull('last_called_at')
                    ->orWhere(fn (Builder $due) => $due->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now()));
            });

        $metrics = [
            'total' => (clone $active)->count(),
            'needs_call' => $needsCall(clone $active)->count(),
            'follow_up_due' => $callable(clone $active)->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now())->count(),
            'never_called' => $callable(clone $active)->whereNull('last_called_at')->count(),
            'unassigned' => (clone $active)->whereDoesntHave('currentAssignment')->count(),
            'suppressed' => (clone $active)->whereNotNull('suppressed_at')->count(),
            'called' => (clone $active)->whereNotNull('last_called_at')->count(),
        ];

        $stageMembers = $campaign->members()->active()->get(['current_stage_id', 'current_stage_entered_at']);
        $funnel = $campaign->stages->map(function (CampaignStage $stage) use ($stageMembers, $metrics): array {
            $members = $stageMembers->where('current_stage_id', $stage->id);
            $ages = $members->pluck('current_stage_entered_at')->filter()->map(fn ($enteredAt) => $enteredAt->diffInSeconds(now()) / 86400);

            return [
                'stage' => $stage,
                'count' => $members->count(),
                'percentage' => $metrics['total'] ? round($members->count() / $metrics['total'] * 100, 1) : 0,
                'average_age' => $ages->isEmpty() ? null : $ages->average(),
                'oldest_age' => $ages->isEmpty() ? null : $ages->max(),
            ];
        });

        return view('campaigns.show', compact('campaign', 'metrics', 'funnel'));
    }

    public function settings(Campaign $campaign): View
    {
        $campaign->load(['eventYear.event']);
        $stages = $campaign->stages()->get()->map(fn (CampaignStage $stage) => $this->stageWithUsage($stage));

        return view('campaigns.settings', [
            'campaign' => $campaign,
            'stages' => $stages,
            'eventYears' => EventYear::query()->with('event')->orderByDesc('year')->get(),
        ]);
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        abort_unless($request->user()->isSystemAdmin(), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'purpose' => ['nullable', 'string'],
            'status' => ['required', Rule::in(Campaign::STATUSES)],
            'event_year_id' => ['nullable', 'integer', 'exists:event_years,id'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
        $campaign->update($validated);

        return back()->with('status', 'Campaign updated.');
    }

    public function drawerCreateStage(Campaign $campaign): View
    {
        return view('campaigns.stages._drawer-create', ['campaign' => $campaign, 'stage' => new CampaignStage]);
    }

    public function storeStage(Request $request, Campaign $campaign): RedirectResponse|View
    {
        abort_unless($request->user()->isSystemAdmin(), 403);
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

    public function drawerEditStage(Campaign $campaign, CampaignStage $campaignStage): View
    {
        $this->ensureStageBelongsToCampaign($campaign, $campaignStage);

        return view('campaigns.stages._drawer-edit', ['campaign' => $campaign, 'stage' => $this->stageWithUsage($campaignStage)]);
    }

    public function stageRow(Campaign $campaign, CampaignStage $campaignStage): View
    {
        $this->ensureStageBelongsToCampaign($campaign, $campaignStage);

        return view('campaigns.stages._row', ['campaign' => $campaign, 'stage' => $this->stageWithUsage($campaignStage)]);
    }

    public function updateStage(Request $request, Campaign $campaign, CampaignStage $campaignStage): RedirectResponse|View
    {
        abort_unless($request->user()->isSystemAdmin(), 403);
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
        $this->ensureStageBelongsToCampaign($campaign, $campaignStage);
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        if ($campaignStage->key === 'do_not_call' && ! $validated['is_active']) {
            return back()->withErrors(['stage' => 'The Do Not Call stage cannot be deactivated.']);
        }
        $campaignStage->update(['is_active' => $validated['is_active']]);

        return $request->headers->get('HX-Request') === 'true'
            ? $this->stageRow($campaign, $campaignStage)
            : back()->with('status', 'Campaign stage status updated.');
    }

    public function reorderStage(Request $request, Campaign $campaign, CampaignStage $campaignStage): RedirectResponse
    {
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

    public function destroyStage(Campaign $campaign, CampaignStage $campaignStage): RedirectResponse
    {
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
}
