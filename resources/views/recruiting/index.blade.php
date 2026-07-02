<x-segment-page segment-name="Recruiting" segment-description="Prospect pipeline workspace optimized for scanning and follow-up." :table-shell="true">
    @php
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['interest_level'] !== '' ? 'Stage: '.$filters['interest_level'] : null,
            $filters['recruited_church_id'] !== '' ? 'Church: '.optional($selectedChurches->get((int) $filters['recruited_church_id']))->display_name : null,
            $filters['hs_grad_year'] !== '' ? 'HS: '.$filters['hs_grad_year'] : null,
            $filters['origin'] !== '' ? 'Origin: '.str($filters['origin'])->replace('_', ' ')->title() : null,
            $filters['major'] !== '' ? 'Major: '.$filters['major'] : null,
        ])->filter()->values();
    @endphp

    <div class="grid grid-cols-[repeat(auto-fit,minmax(7.5rem,1fr))] gap-2">
        @include('segments._metric-card', ['label' => 'Prospects', 'value' => $stats['recruiting_people']])
        @include('segments._metric-card', ['label' => 'Missing contact', 'value' => $stats['missing_contact']])
        @foreach ($pipeline as $level)
            @include('segments._metric-card', [
                'label' => $level['level'],
                'value' => $level['count'],
                'href' => route('recruiting.index', array_filter(array_merge(request()->except('page'), ['interest_level' => $level['level']]))),
            ])
        @endforeach
    </div>

    <x-flash-message />

    <x-segments.table
        rows-id="recruiting-rows"
        :records="$people"
        route-name="recruiting.index"
        resource="{{ $resource }}"
        result-label="prospects"
        search-placeholder="Search prospects..."
        empty-message="No prospects match the current filters."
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
        bulk-email-url="{{ route('recruiting.bulk-emails') }}"
        bulk-export-url="{{ route('recruiting.bulk-export') }}"
        filter-drawer-url="{{ route('recruiting.filters', request()->query()) }}"
        loading-label="prospects"
    >
        @foreach ($people as $person)
            @include('segments.recruiting._row', ['person' => $person])
        @endforeach
    </x-segments.table>
</x-segment-page>
