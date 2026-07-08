<x-segment-page segment-name="Ministry" segment-description="Pastors, assistants, church workers, youth contacts, and ministry prospects." :table-shell="true">
    @php
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['ministry_role'] !== '' ? 'Role: '.(App\Models\Person::MINISTRY_ROLE_OPTIONS[$filters['ministry_role']] ?? $filters['ministry_role']) : null,
            $filters['home_church_id'] !== '' ? 'Church: '.optional($selectedChurches->get((int) $filters['home_church_id']))->display_name : null,
            $filters['missing_home_church'] === 'yes' ? 'Missing church' : null,
            $filters['missing_contact'] === 'yes' ? 'Missing contact' : null,
        ])->filter()->values();
    @endphp

    <div class="grid grid-cols-[repeat(auto-fit,minmax(7.5rem,1fr))] gap-2">
        @include('segments._metric-card', ['label' => 'Ministry profiles', 'value' => $stats['ministry_people'], 'href' => route('segments.ministry.index')])
        @include('segments._metric-card', ['label' => 'Missing church', 'value' => $stats['missing_home_church'], 'href' => route('segments.ministry.index', array_filter(array_merge(request()->except('page'), ['missing_home_church' => 'yes'])))])
        @include('segments._metric-card', ['label' => 'Missing contact', 'value' => $stats['missing_contact'], 'href' => route('segments.ministry.index', array_filter(array_merge(request()->except('page'), ['missing_contact' => 'yes'])))])
        @foreach ($roleCounts as $role)
            @include('segments._metric-card', ['label' => $role['label'], 'value' => $role['count'], 'href' => $role['href']])
        @endforeach
    </div>

    <x-flash-message />

    <x-segments.table
        rows-id="ministry-rows"
        :records="$people"
        route-name="segments.ministry.index"
        resource="{{ $resource }}"
        result-label="ministry people"
        search-placeholder="Search ministry people..."
        empty-message="No ministry people match the current filters."
        :filters="$filters"
        :active-filters="$activeFilters"
        :available-columns="$availableColumns"
        :selected-columns="$selectedColumns"
        :sortable-columns="$sortableColumns"
        :sort="$sort"
        :per-page="$perPage"
        :per-page-options="$perPageOptions"
        per-page-cookie-name="{{ $perPageCookieName }}"
        preference-cookie-scope="{{ $preferenceCookieScope }}"
        density="{{ $density }}"
        density-cookie-name="{{ $densityCookieName }}"
        :saved-views="$savedViews"
        :current-view="$currentView"
        :system-views="$systemViews"
        bulk-email-url="{{ route('segments.ministry.bulk-emails') }}"
        bulk-export-url="{{ route('segments.ministry.bulk-export') }}"
        bulk-apply-tag-url="{{ route('segments.ministry.bulk-apply-tag') }}"
        :bulk-tag-options="$tagOptions"
        filter-drawer-url="{{ route('segments.ministry.filters', request()->query()) }}"
        loading-label="ministry people"
    >
        @foreach ($people as $person)
            @include('segments.ministry._row', ['person' => $person])
        @endforeach
    </x-segments.table>
</x-segment-page>
