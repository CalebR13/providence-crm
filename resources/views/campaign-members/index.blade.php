<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div><a href="{{ route('campaigns.index') }}" class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-300 hover:text-white">Campaigns</a><h1 class="mt-1 text-3xl font-semibold text-white">{{ $campaign->name }}</h1><p class="mt-2 text-sm text-slate-300">{{ $campaign->purpose ?: 'Outreach call campaign' }}</p></div>
            <div class="flex items-center gap-2"><span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-white">{{ $campaign->status }}</span>@if ($campaign->eventYear)<span class="rounded-full bg-cyan-400/15 px-3 py-1 text-xs font-semibold text-cyan-100">{{ $campaign->eventYear->display_name }}</span>@endif</div>
        </div>
    </x-slot>

    <div class="crm-shell crm-table-shell space-y-3 py-4">
        <div class="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2">
            @include('segments._metric-card', ['label' => 'Members', 'value' => $stats['total'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id])])
            @include('segments._metric-card', ['label' => 'My Call List', 'value' => $stats['assigned_to_me'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [auth()->id()], 'callability' => 'callable'])])
            @include('segments._metric-card', ['label' => 'Never Called', 'value' => $stats['never_called'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'callability' => 'callable', 'call_status' => 'never'])])
            @include('segments._metric-card', ['label' => 'Follow-up Due', 'value' => $stats['follow_up_due'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'follow_up' => 'due', 'callability' => 'callable'])])
            @include('segments._metric-card', ['label' => 'Do Not Call', 'value' => $stats['suppressed'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'callability' => 'suppressed'])])
        </div>
        <x-flash-message />

        <section class="crm-panel p-4" x-data="{ open: false }">
            <div class="flex items-center justify-between gap-3"><div><h2 class="font-semibold text-slate-950">Add existing person</h2><p class="text-sm text-slate-500">Membership is campaign-specific and does not change recruiting.</p></div><button type="button" class="crm-button-secondary" @click="open = !open"><x-lucide-user-plus class="h-4 w-4" /> Add member</button></div>
            <form x-show="open" x-transition method="POST" action="{{ route('campaigns.members.store', $campaign) }}" class="mt-4 grid gap-3 border-t border-slate-200 pt-4 md:grid-cols-3" style="display: none;">
                @csrf
                <x-person-search-select name="person_id" label="Person" :required="true" :allow-empty="false" :show-selected-details="true" :min-chars="2" />
                <label class="block"><span class="text-sm font-semibold text-slate-700">Initial stage</span><select name="stage_id" class="crm-select mt-1">@foreach ($campaign->stages->where('is_active', true) as $stage)<option value="{{ $stage->id }}">{{ $stage->name }}</option>@endforeach</select></label>
                <label class="block"><span class="text-sm font-semibold text-slate-700">Caller</span><select name="assignee_id" class="crm-select mt-1"><option value="">Unassigned</option>@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}">{{ $assignee->name }}</option>@endforeach</select></label>
                <div class="md:col-span-3 flex justify-end"><button class="crm-button-primary" type="submit">Add to campaign</button></div>
            </form>
        </section>

        <x-segments.table
            rows-id="campaign-member-rows" :records="$members" route-name="campaign-members.index" resource="{{ $resource }}" result-label="members"
            search-placeholder="Search campaign members..." empty-message="No campaign members match these filters." :filters="$filters" :active-filters="$activeFilters"
            :available-columns="$availableColumns" :selected-columns="$selectedColumns" :export-columns="$exportColumns" :sortable-columns="$sortableColumns" :sort="$sort"
            :per-page="$perPage" :per-page-options="$perPageOptions" per-page-cookie-name="{{ $perPageCookieName }}" preference-cookie-scope="{{ $preferenceCookieScope }}"
            density="{{ $density }}" density-cookie-name="{{ $densityCookieName }}" :saved-views="$savedViews" :current-view="$currentView" :system-views="$systemViews"
            bulk-email-url="{{ route('campaign-members.bulk-emails') }}" bulk-export-url="{{ route('campaign-members.bulk-export') }}"
            bulk-recruiter-url="{{ route('campaign-members.bulk-assign') }}" bulk-stage-url="{{ route('campaign-members.bulk-stage') }}" :bulk-stage-options="$campaign->stages->where('is_active', true)"
            :bulk-recruiter-options="$assignees" bulk-assignee-label="Caller" bulk-record-label="campaign members"
            filter-drawer-url="{{ route('campaign-members.index', request()->query()) }}" create-url="{{ route('campaign-members.index', ['campaign_id' => $campaign->id]) }}" loading-label="campaign members"
        >
            <x-slot name="filtersBar">
                <form method="GET" action="{{ route('campaign-members.index') }}" class="flex flex-wrap items-end gap-2">
                    <input type="hidden" name="campaign_id" value="{{ $campaign->id }}"><input type="hidden" name="search" value="{{ $filters['search'] }}"><input type="hidden" name="call_status" value="{{ $filters['call_status'] }}">
                    @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                    <label><span class="block text-[11px] font-bold uppercase tracking-wide text-slate-500">Stage</span><select name="stage_ids[]" class="crm-select-dense"><option value="">All stages</option>@foreach ($campaign->stages as $stage)<option value="{{ $stage->id }}" @selected(in_array($stage->id, $filters['stage_ids']))>{{ $stage->name }}</option>@endforeach</select></label>
                    <label><span class="block text-[11px] font-bold uppercase tracking-wide text-slate-500">Caller</span><select name="assignee_ids[]" class="crm-select-dense"><option value="">All callers</option><option value="__unassigned" @selected(in_array('__unassigned', $filters['assignee_ids'], true))>Unassigned</option>@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}" @selected(in_array($assignee->id, $filters['assignee_ids'], true))>{{ $assignee->name }}</option>@endforeach</select></label>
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
