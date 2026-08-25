<x-app-layout>
    <x-slot name="header">
        @include('campaigns._header', ['campaign' => $campaign])
    </x-slot>

    <div class="crm-shell crm-table-shell space-y-3 py-4">
        <div class="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2">
            @include('segments._metric-card', ['label' => 'All People', 'value' => $stats['total'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id])])
            @include('segments._metric-card', ['label' => 'My People', 'value' => $stats['assigned_to_me'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [auth()->id()]])])
            @include('segments._metric-card', ['label' => 'My People who need a call', 'value' => $stats['assigned_needs_call'], 'href' => route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [auth()->id()], 'queue' => 'needs_call'])])
        </div>
        <x-flash-message />

        <x-segments.table
            rows-id="campaign-member-rows" :records="$members" route-name="campaign-members.index" resource="{{ $resource }}" result-label="members"
            search-placeholder="Search campaign members..." empty-message="No campaign members match these filters." :filters="$filters" :active-filters="$activeFilters"
            :print-title="$campaign->name"
            :print-description="$campaign->purpose ?: 'Outreach call campaign'"
            :print-filters="$activeFilters"
            :available-columns="$availableColumns" :selected-columns="$selectedColumns" :export-columns="$exportColumns" :sortable-columns="$sortableColumns" :sort="$sort"
            :per-page="$perPage" :per-page-options="$perPageOptions" per-page-cookie-name="{{ $perPageCookieName }}" preference-cookie-scope="{{ $preferenceCookieScope }}"
            density="{{ $density }}" density-cookie-name="{{ $densityCookieName }}" :saved-views="$savedViews" :current-view="$currentView" :system-views="$systemViews"
            bulk-email-url="{{ route('campaign-members.bulk-emails', ['campaign_id' => $campaign->id]) }}" bulk-export-url="{{ route('campaign-members.bulk-export', ['campaign_id' => $campaign->id]) }}"
            bulk-recruiter-url="{{ route('campaign-members.bulk-assign', ['campaign_id' => $campaign->id]) }}" bulk-stage-url="{{ route('campaign-members.bulk-stage', ['campaign_id' => $campaign->id]) }}" :bulk-stage-options="$campaign->stages->where('is_active', true)"
            :bulk-recruiter-options="$assignees" bulk-assignee-label="Caller" bulk-record-label="campaign members"
            filter-drawer-url="{{ route('campaign-members.index', request()->query()) }}" create-url="{{ route('campaign-members.index', ['campaign_id' => $campaign->id]) }}" create-drawer-url="{{ route('campaigns.members.drawer.create', $campaign) }}" create-drawer-key="campaigns:{{ $campaign->id }}:members.create" loading-label="campaign members"
            :clear-filters-params="['campaign_id' => $campaign->id]"
        >
            <x-slot name="filtersBar">
                <form method="GET" action="{{ route('campaign-members.index') }}" x-data="{ open: null, toggle(panel) { this.open = this.open === panel ? null : panel } }" @keydown.escape.window="open = null" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="campaign_id" value="{{ $campaign->id }}"><input type="hidden" name="search" value="{{ $filters['search'] }}">
                    @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                    <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                    @foreach (['call_status', 'queue', 'callability', 'follow_up', 'has_phone'] as $operationalFilter)<input type="hidden" name="{{ $operationalFilter }}" value="{{ $filters[$operationalFilter] }}">@endforeach
                    <x-checkbox-filter-popover panel="stage" name="stage_ids" label="Stage" :options="$campaign->stages->map(fn ($stage) => ['value' => $stage->id, 'label' => $stage->name])" :selected="$filters['stage_ids']" />
                    <x-checkbox-filter-popover panel="caller" name="assignee_ids" label="Caller" :options="collect([['value' => '__unassigned', 'label' => 'Unassigned']])->concat($assignees->map(fn ($assignee) => ['value' => $assignee->id, 'label' => $assignee->name]))" :selected="$filters['assignee_ids']" />
                    <x-checkbox-filter-popover panel="tags" name="tag_ids" label="Tags" :options="$tagOptions->map(fn ($tag) => ['value' => $tag->id, 'label' => $tag->name])" :selected="$filters['tag_ids']" empty-text="No active person tags available." width="w-[28rem]" />
                    <x-checkbox-filter-popover panel="role" name="ministry_role" label="Role" :options="collect($ministryRoleOptions)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])" :selected="$filters['ministry_role']" />
                    <x-checkbox-filter-popover panel="state" name="states" label="State" :options="$states->map(fn ($state) => ['value' => $state, 'label' => $state])" :selected="$filters['states']" empty-text="No home-church states available." />
                </form>
            </x-slot>
            @foreach ($members as $member) @include('campaign-members._row', ['member' => $member]) @endforeach
        </x-segments.table>
    </div>
</x-app-layout>
