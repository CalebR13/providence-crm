<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div><a href="{{ route('campaigns.index') }}" class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-300 hover:text-white">Campaigns</a><h1 class="mt-1 text-3xl font-semibold text-white">{{ $campaign->name }}</h1><p class="mt-2 text-sm text-slate-300">{{ $campaign->purpose ?: 'Outreach call campaign' }}</p></div>
            <div class="flex items-center gap-2"><span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-white">{{ $campaign->status }}</span>@if ($campaign->eventYear)<span class="rounded-full bg-cyan-400/15 px-3 py-1 text-xs font-semibold text-cyan-100">{{ $campaign->eventYear->display_name }}</span>@endif</div>
        </div>
    </x-slot>

    <div class="crm-shell crm-table-shell space-y-3 py-4">
        @include('campaigns._tabs', ['active' => 'members'])
        <div class="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2">
            @include('segments._metric-card', ['label' => 'Members', 'value' => $stats['total'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id])])
            @include('segments._metric-card', ['label' => 'Needs Call', 'value' => $stats['needs_call'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'queue' => 'needs_call'])])
            @include('segments._metric-card', ['label' => 'My Needs Call', 'value' => $stats['assigned_to_me'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [auth()->id()], 'queue' => 'needs_call'])])
            @include('segments._metric-card', ['label' => 'Never Called', 'value' => $stats['never_called'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'callability' => 'callable', 'call_status' => 'never'])])
            @include('segments._metric-card', ['label' => 'Follow-up Due', 'value' => $stats['follow_up_due'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'follow_up' => 'due', 'callability' => 'callable'])])
            @include('segments._metric-card', ['label' => 'Do Not Call', 'value' => $stats['suppressed'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'callability' => 'suppressed'])])
        </div>
        <x-flash-message />

        <div class="crm-print-exclude flex justify-end"><button type="button" class="crm-button-primary" onclick="window.crmDrawers?.openRecordDrawer(@js(route('campaigns.members.drawer.create', $campaign)), @js('campaigns:'.$campaign->id.':members.create'), @js(route('campaign-members.index', ['campaign_id' => $campaign->id])))"><x-lucide-user-plus class="h-4 w-4" /> Add people</button></div>

        <x-segments.table
            rows-id="campaign-member-rows" :records="$members" route-name="campaign-members.index" resource="{{ $resource }}" result-label="members"
            search-placeholder="Search campaign members..." empty-message="No campaign members match these filters." :filters="$filters" :active-filters="$activeFilters"
            :print-title="$campaign->name"
            :print-description="$campaign->purpose ?: 'Outreach call campaign'"
            :print-filters="$activeFilters"
            :available-columns="$availableColumns" :selected-columns="$selectedColumns" :export-columns="$exportColumns" :sortable-columns="$sortableColumns" :sort="$sort"
            :per-page="$perPage" :per-page-options="$perPageOptions" per-page-cookie-name="{{ $perPageCookieName }}" preference-cookie-scope="{{ $preferenceCookieScope }}"
            density="{{ $density }}" density-cookie-name="{{ $densityCookieName }}" :saved-views="$savedViews" :current-view="$currentView" :system-views="$systemViews"
            bulk-email-url="{{ route('campaign-members.bulk-emails') }}" bulk-export-url="{{ route('campaign-members.bulk-export') }}"
            bulk-recruiter-url="{{ route('campaign-members.bulk-assign') }}" bulk-stage-url="{{ route('campaign-members.bulk-stage') }}" :bulk-stage-options="$campaign->stages->where('is_active', true)"
            :bulk-recruiter-options="$assignees" bulk-assignee-label="Caller" bulk-record-label="campaign members"
            filter-drawer-url="{{ route('campaign-members.index', request()->query()) }}" create-url="{{ route('campaign-members.index', ['campaign_id' => $campaign->id]) }}" create-drawer-url="{{ route('campaigns.members.drawer.create', $campaign) }}" create-drawer-key="campaigns:{{ $campaign->id }}:members.create" loading-label="campaign members"
            :clear-filters-params="['campaign_id' => $campaign->id]"
        >
            <x-slot name="filtersBar">
                <form method="GET" action="{{ route('campaign-members.index') }}" class="flex flex-wrap items-end gap-2">
                    <input type="hidden" name="campaign_id" value="{{ $campaign->id }}"><input type="hidden" name="search" value="{{ $filters['search'] }}">
                    @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                    <div class="w-64"><x-multi-select-combobox name="stage_ids" label="Stage" :options="$campaign->stages->map(fn ($stage) => ['value' => $stage->id, 'label' => $stage->name])" :selected="$filters['stage_ids']" placeholder="All stages" /></div>
                    <div class="w-64"><x-multi-select-combobox name="assignee_ids" label="Caller" :options="collect([['value' => '__unassigned', 'label' => 'Unassigned']])->concat($assignees->map(fn ($assignee) => ['value' => $assignee->id, 'label' => $assignee->name]))" :selected="$filters['assignee_ids']" placeholder="All callers" /></div>
                    <label><span class="block text-[11px] font-bold uppercase tracking-wide text-slate-500">Call status</span><select name="call_status" class="crm-select-dense"><option value="">Any</option><option value="never" @selected($filters['call_status'] === 'never')>Never called</option><option value="called" @selected($filters['call_status'] === 'called')>Called</option></select></label>
                    <label><span class="block text-[11px] font-bold uppercase tracking-wide text-slate-500">Work queue</span><select name="queue" class="crm-select-dense"><option value="">Any</option><option value="needs_call" @selected($filters['queue'] === 'needs_call')>Needs call</option></select></label>
                    <label><span class="block text-[11px] font-bold uppercase tracking-wide text-slate-500">Callability</span><select name="callability" class="crm-select-dense"><option value="">Any</option><option value="callable" @selected($filters['callability'] === 'callable')>Callable</option><option value="suppressed" @selected($filters['callability'] === 'suppressed')>Do not call</option></select></label>
                    <label><span class="block text-[11px] font-bold uppercase tracking-wide text-slate-500">Follow-up</span><select name="follow_up" class="crm-select-dense"><option value="">Any</option><option value="due" @selected($filters['follow_up'] === 'due')>Due</option><option value="upcoming" @selected($filters['follow_up'] === 'upcoming')>Upcoming</option><option value="none" @selected($filters['follow_up'] === 'none')>None</option></select></label>
                    <label><span class="block text-[11px] font-bold uppercase tracking-wide text-slate-500">Phone</span><select name="has_phone" class="crm-select-dense"><option value="">Any</option><option value="yes" @selected($filters['has_phone'] === 'yes')>Has phone</option><option value="no" @selected($filters['has_phone'] === 'no')>Missing phone</option></select></label>
                    <button class="crm-button-secondary" type="submit">Apply</button>
                </form>
            </x-slot>
            @foreach ($members as $member) @include('campaign-members._row', ['member' => $member]) @endforeach
        </x-segments.table>
    </div>
</x-app-layout>
