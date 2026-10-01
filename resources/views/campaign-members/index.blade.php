<x-app-layout>
    <x-slot name="header">
        @include('campaigns._header', ['campaign' => $campaign, 'canManage' => $canManage])
    </x-slot>

    <div class="crm-shell crm-table-shell space-y-3 py-4">
        @include('campaign-members._metrics')
        <x-flash-message />
        @unless ($campaign->isActive())<div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"><strong>This campaign is read-only.</strong> Members and history remain available for reference and export.</div>@endunless

        <x-segments.table
            rows-id="campaign-member-rows" :records="$members" route-name="campaign-members.index" resource="{{ $resource }}" result-label="members"
            search-placeholder="Search campaign members..." empty-message="No campaign members match these filters." :filters="$filters" :active-filters="$activeFilters"
            :print-title="$campaign->name"
            :print-description="$campaign->purpose ?: 'Outreach call campaign'"
            :print-filters="$activeFilters"
            :available-columns="$availableColumns" :selected-columns="$selectedColumns" :export-columns="$exportColumns" :sortable-columns="$sortableColumns" :sort="$sort"
            :per-page="$perPage" :per-page-options="$perPageOptions" per-page-cookie-name="{{ $perPageCookieName }}" preference-cookie-scope="{{ $preferenceCookieScope }}"
            density="{{ $density }}" density-cookie-name="{{ $densityCookieName }}" :saved-views="$savedViews" :current-view="$currentView" :system-views="$systemViews"
            :bulk-email-url="$canManage ? route('campaign-members.bulk-emails', ['campaign_id' => $campaign->id]) : null" :bulk-export-url="$canManage ? route('campaign-members.bulk-export', ['campaign_id' => $campaign->id]) : null"
             :bulk-recruiter-url="$canManage && $campaign->isActive() ? route('campaign-members.bulk-assign', ['campaign_id' => $campaign->id]) : null" :bulk-stage-url="$canManage && $campaign->isActive() ? route('campaign-members.bulk-stage', ['campaign_id' => $campaign->id]) : null" :bulk-remove-url="$canManage && $campaign->isActive() ? route('campaign-members.bulk-remove', ['campaign_id' => $campaign->id]) : null" :bulk-stage-options="$campaign->stages->where('is_active', true)"
            :bulk-recruiter-options="$assignees" bulk-assignee-label="Caller" bulk-record-label="campaign members"
            filter-drawer-url="{{ route('campaign-members.index', request()->query()) }}" :create-url="$canManage && $campaign->isActive() ? route('campaign-members.index', ['campaign_id' => $campaign->id]) : false" :create-drawer-url="$canManage && $campaign->isActive() ? route('campaigns.members.drawer.create', $campaign) : false" create-drawer-key="campaigns:{{ $campaign->id }}:members.create" loading-label="campaign members"
            :clear-filters-params="['campaign_id' => $campaign->id]"
            refresh-url="{{ route('campaign-members.index', $tableContext) }}"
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
            @foreach ($members as $member) @include('campaign-members._row', ['member' => $member, 'tableContext' => $tableContext]) @endforeach
        </x-segments.table>
    </div>
</x-app-layout>
