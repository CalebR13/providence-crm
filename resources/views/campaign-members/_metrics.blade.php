<div id="campaign-member-metrics" @if ($oob ?? false) hx-swap-oob="outerHTML" @endif>
    <div class="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2">
        @include('segments._metric-card', ['label' => 'All People', 'value' => $stats['total'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id])])
        @include('segments._metric-card', ['label' => 'My People', 'value' => $stats['assigned_to_me'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [auth()->id()]])])
        @include('segments._metric-card', ['label' => 'My People who need a call', 'value' => $stats['assigned_needs_call'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [auth()->id()], 'queue' => 'needs_call'])])
    </div>
</div>
