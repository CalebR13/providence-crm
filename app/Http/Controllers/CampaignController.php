<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignStage;
use App\Models\EventYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function store(Request $request): RedirectResponse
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

        return redirect()->route('campaign-members.index', ['campaign_id' => $campaign->id])
            ->with('status', 'Campaign created.');
    }

    public function show(Campaign $campaign): RedirectResponse
    {
        return redirect()->route('campaign-members.index', ['campaign_id' => $campaign->id]);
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

    public function storeStage(Request $request, Campaign $campaign): RedirectResponse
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
        $campaign->stages()->create([
            'name' => $validated['name'],
            'key' => $key,
            'reporting_category' => ($validated['reporting_category'] ?? null) ?: null,
            'is_terminal' => (bool) ($validated['is_terminal'] ?? false),
            'position' => ((int) $campaign->stages()->max('position')) + 1,
        ]);

        return back()->with('status', 'Campaign stage added.');
    }

    public function updateStage(Request $request, Campaign $campaign, CampaignStage $campaignStage): RedirectResponse
    {
        abort_unless($request->user()->isSystemAdmin(), 403);
        abort_unless((int) $campaignStage->campaign_id === (int) $campaign->id, 404);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'position' => ['required', 'integer', 'min:1'],
            'reporting_category' => ['nullable', 'string', 'max:80'],
            'is_terminal' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $campaignStage->update(array_merge($validated, [
            'is_terminal' => (bool) ($validated['is_terminal'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? false),
        ]));

        return back()->with('status', 'Campaign stage updated.');
    }
}
