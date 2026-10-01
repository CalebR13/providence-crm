<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-cyan-300">Outreach</p>
                <h1 class="mt-1 text-3xl font-semibold text-white">Campaigns</h1>
                <p class="mt-2 text-sm text-slate-300">Independent calling efforts with their own stages, assignments, and history.</p>
            </div>
            @if (auth()->user()->canEditSegment(App\Models\SegmentScope::CAMPAIGNS))<button type="button" hx-get="{{ route('campaigns.drawer.create') }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary"><x-lucide-plus class="h-4 w-4" /> New campaign</button>@endif
        </div>
    </x-slot>

    <div class="crm-shell space-y-4 py-5">
        <x-flash-message />

        <div class="flex justify-end">
            <form method="GET" action="{{ route('campaigns.index') }}" class="flex items-center gap-2">
                <label for="campaign-status" class="text-sm font-semibold text-slate-600">Show</label>
                <select id="campaign-status" name="status" class="crm-select-dense" onchange="this.form.submit()">
                    <option value="" @selected($statusFilter === null)>Current campaigns</option>
                    @foreach (App\Models\Campaign::STATUSES as $status)<option value="{{ $status }}" @selected($statusFilter === $status)>{{ str($status)->headline() }}</option>@endforeach
                    <option value="all" @selected($statusFilter === 'all')>All campaigns</option>
                </select>
            </form>
        </div>

        <section class="crm-panel overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"><tr><th class="px-6 py-3">Campaign</th><th class="px-6 py-3">Status</th><th class="px-6 py-3 text-right">Members</th><th class="px-6 py-3 text-right">Needs call</th><th class="px-6 py-3 text-right">Follow-up due</th><th class="px-6 py-3 text-right">Unassigned</th><th class="px-6 py-3 text-right">Actions</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($campaigns as $campaign)
                            @php($campaignUrl = route('campaign-members.index', ['campaign_id' => $campaign->id]))
                            <tr class="cursor-pointer transition hover:bg-cyan-50/50 focus-visible:bg-cyan-50/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-cyan-500" onclick="if (!event.target.closest('a, button, input, select, textarea')) window.location.href = @js($campaignUrl)" onkeydown="if (event.target === this && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); window.location.href = @js($campaignUrl); }" role="link" tabindex="0" aria-label="Open {{ $campaign->name }} campaign">
                                <td class="px-6 py-4"><a href="{{ $campaignUrl }}" class="font-semibold text-slate-950 hover:text-cyan-700">{{ $campaign->name }}</a><p class="mt-1 max-w-md whitespace-normal text-sm leading-5 text-slate-500">{{ $campaign->purpose ?: 'Campaign calling workspace' }}</p></td>
                                <td class="px-6 py-4"><span @class(['rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-wide', 'bg-emerald-50 text-emerald-700' => $campaign->status === 'active', 'bg-amber-50 text-amber-700' => $campaign->status === 'completed', 'bg-slate-100 text-slate-600' => $campaign->status === 'archived'])>{{ $campaign->status }}</span></td>
                                <td class="px-6 py-4 text-right font-semibold text-slate-900">{{ number_format($campaign->active_members_count) }}</td>
                                <td class="px-6 py-4 text-right font-semibold text-slate-900">{{ number_format($campaign->needs_call_count) }}</td>
                                <td class="px-6 py-4 text-right font-semibold text-slate-900">{{ number_format($campaign->follow_up_due_count) }}</td>
                                <td class="px-6 py-4 text-right font-semibold text-slate-900">{{ number_format($campaign->unassigned_count) }}</td>
                                <td class="px-6 py-4"><div class="flex justify-end">@if (auth()->user()->canEditSegment(App\Models\SegmentScope::CAMPAIGNS))<a href="{{ route('campaigns.settings', $campaign) }}" class="crm-button-secondary"><x-lucide-settings class="h-4 w-4" /> Settings</a>@endif</div></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-6 py-12 text-center text-slate-500"><x-lucide-megaphone class="mx-auto h-9 w-9 text-slate-400" /><p class="mt-3 font-semibold">No campaigns match this filter.</p></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
