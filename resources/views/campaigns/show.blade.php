<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div><a href="{{ route('campaigns.index') }}" class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-300 hover:text-white">Campaigns</a><h1 class="mt-1 text-3xl font-semibold text-white">{{ $campaign->name }}</h1><p class="mt-2 text-sm text-slate-300">{{ $campaign->purpose ?: 'Outreach call campaign' }}</p></div>
            <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-white">{{ $campaign->status }}</span>
        </div>
    </x-slot>

    <div class="crm-shell space-y-5 py-5">
        @include('campaigns._tabs', ['active' => 'overview'])
        <x-flash-message />
        <div class="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-3">
            @include('segments._metric-card', ['label' => 'Active', 'value' => $metrics['total'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id])])
            @include('segments._metric-card', ['label' => 'Needs Call', 'value' => $metrics['needs_call'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'queue' => 'needs_call'])])
            @include('segments._metric-card', ['label' => 'Follow-up Due', 'value' => $metrics['follow_up_due'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'callability' => 'callable', 'follow_up' => 'due'])])
            @include('segments._metric-card', ['label' => 'Never Called', 'value' => $metrics['never_called'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'callability' => 'callable', 'call_status' => 'never'])])
            @include('segments._metric-card', ['label' => 'Unassigned', 'value' => $metrics['unassigned'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => ['__unassigned']])])
            @include('segments._metric-card', ['label' => 'Suppressed', 'value' => $metrics['suppressed'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'callability' => 'suppressed'])])
            @include('segments._metric-card', ['label' => 'Called', 'value' => $metrics['called'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'call_status' => 'called'])])
        </div>

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5"><p class="text-sm font-semibold uppercase tracking-[0.18em] text-sky-600">Pipeline</p><h2 class="mt-1 text-xl font-semibold text-slate-950">Stage funnel</h2><p class="mt-1 text-sm text-slate-500">Age is measured from the event that placed each member in their current stage.</p></div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"><tr><th class="px-6 py-3">Stage</th><th class="px-6 py-3">Members</th><th class="px-6 py-3">Share</th><th class="px-6 py-3">Average age</th><th class="px-6 py-3">Oldest</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($funnel as $row)
                            <tr><td class="px-6 py-4"><a class="font-semibold text-sky-700 hover:text-sky-900" href="{{ route('campaign-members.index', ['campaign_id' => $campaign->id, 'stage_ids' => [$row['stage']->id]]) }}">{{ $row['stage']->name }}</a>@if ($row['stage']->is_terminal)<span class="ml-2 text-xs text-slate-400">Terminal</span>@endif</td><td class="px-6 py-4 font-semibold text-slate-950">{{ number_format($row['count']) }}</td><td class="px-6 py-4 text-slate-600">{{ number_format($row['percentage'], 1) }}%</td><td class="px-6 py-4 text-slate-600">{{ $row['average_age'] === null ? 'N/A' : number_format($row['average_age'], 1).' days' }}</td><td class="px-6 py-4 text-slate-600">{{ $row['oldest_age'] === null ? 'N/A' : number_format($row['oldest_age'], 1).' days' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
