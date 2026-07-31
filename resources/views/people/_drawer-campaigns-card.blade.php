@php
    $activeMemberships = $person->campaignMembers->whereNull('inactive_at');
    $availableCampaigns = $campaignEnrollmentCampaigns->reject(fn ($campaign) => $activeMemberships->contains('campaign_id', $campaign->id))->values();
    $stagesByCampaign = $availableCampaigns->mapWithKeys(fn ($campaign) => [
        (string) $campaign->id => $campaign->stages->map(fn ($stage) => ['id' => $stage->id, 'name' => $stage->name])->values(),
    ]);
@endphp

<section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-600">Campaigns</p>
            <p class="mt-1 text-xs text-slate-500">Campaign-specific stage and caller assignments.</p>
        </div>
    </div>

    <div class="mt-3 space-y-2">
        @forelse ($activeMemberships as $membership)
            <a href="{{ route('campaign-members.index', ['campaign_id' => $membership->campaign_id, 'drawer' => 'campaign-members:'.$membership->id]) }}" class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-2.5 transition hover:bg-cyan-50">
                <span class="min-w-0"><span class="block truncate font-semibold text-slate-900">{{ $membership->campaign->name }}</span><span class="text-xs text-slate-500">{{ $membership->currentStage?->name ?: 'No stage' }} · {{ $membership->currentAssignment?->user?->name ?: 'Unassigned' }}</span></span>
                <x-lucide-chevron-right class="h-4 w-4 shrink-0 text-slate-400" />
            </a>
        @empty
            <p class="text-sm text-slate-500">Not currently in a campaign.</p>
        @endforelse
    </div>

    @if ($availableCampaigns->isNotEmpty())
        <details class="mt-3 border-t border-slate-200 pt-3">
            <summary class="cursor-pointer text-sm font-semibold text-cyan-700">Add to campaign</summary>
            <form method="POST" action="{{ route('people.campaign-memberships.store', $person) }}" class="mt-3 space-y-3" x-data='{ campaignId: "", stageId: "", stagesByCampaign: @json($stagesByCampaign) }'>
                @csrf
                <select name="campaign_id" x-model="campaignId" @change="stageId = ''" class="crm-select-dense" required>
                    <option value="" disabled>Select campaign</option>
                    @foreach ($availableCampaigns as $campaign)<option value="{{ $campaign->id }}">{{ $campaign->name }}</option>@endforeach
                </select>
                <select name="stage_id" x-model="stageId" class="crm-select-dense" required :disabled="!campaignId">
                    <option value="" disabled>Select initial stage</option>
                    <template x-for="stage in (stagesByCampaign[campaignId] || [])" :key="stage.id"><option :value="String(stage.id)" x-text="stage.name"></option></template>
                </select>
                <select name="assignee_id" class="crm-select-dense"><option value="">Unassigned</option>@foreach ($campaignEnrollmentCallers as $caller)<option value="{{ $caller->id }}">{{ $caller->name }}</option>@endforeach</select>
                <div class="flex justify-end"><button type="submit" class="crm-button-primary">Add to campaign</button></div>
            </form>
        </details>
    @endif
</section>
