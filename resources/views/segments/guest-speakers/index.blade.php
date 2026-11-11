<x-segment-page
    segment-name="Guest Speakers"
    segment-description="Speaker history, event assignments, usage gaps, preferences, and contact details."
    :table-shell="true"
    :create-href="route('people.create', ['profile' => 'guest_speaker'])"
    create-type="guest-speaker"
    :create-drawer-href="route('people.drawer.create', ['profile' => 'guest_speaker'])"
    create-drawer-key="people.create.guest_speaker"
>
    @php
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['event_id'] !== '' ? 'Event series: '.($selectedEvent?->name ?? $filters['event_id']) : null,
            $filters['event_year_id'] !== '' ? 'Occurrence: '.($selectedEventYear?->display_name ?? $filters['event_year_id']) : null,
            $filters['year'] !== '' ? 'Year: '.$filters['year'] : null,
            $filters['status'] !== '' ? 'Status: '.str($filters['status'])->replace('_', ' ')->title() : null,
            $filters['not_spoken_in_last'] !== '' ? 'Not used in last '.$filters['not_spoken_in_last'].' years' : null,
            $filters['not_spoken_since'] !== '' ? 'Not used after '.$filters['not_spoken_since'] : null,
            $filters['max_used_count'] !== '' ? 'Used '.$filters['max_used_count'].' or fewer times' : null,
            $filters['ministry_role'] !== '' ? 'Role: '.(App\Models\Person::MINISTRY_ROLE_OPTIONS[$filters['ministry_role']] ?? $filters['ministry_role']) : null,
            $filters['gender'] !== '' ? 'Gender: '.str($filters['gender'])->title() : null,
            $filters['pbc_grad_year'] !== '' ? 'PBC: '.$filters['pbc_grad_year'] : null,
            $filters['pbc_grad'] === 'yes' ? 'PBC grad' : null,
            $filters['pbc_grad'] === 'no' ? 'Not PBC grad' : null,
            $filters['home_church_id'] !== '' ? 'Church: '.optional($selectedChurches->get((int) $filters['home_church_id']))->display_name : null,
            $filters['missing_contact'] === 'yes' ? 'Missing contact' : null,
        ])->filter()->values();
    @endphp

    <div class="grid grid-cols-[repeat(auto-fit,minmax(7.5rem,1fr))] gap-2">
        @include('segments._metric-card', ['label' => 'Guest speakers', 'value' => $stats['guest_speakers'], 'href' => route('segments.guest-speakers.index')])
        @include('segments._metric-card', ['label' => 'Not used 2 yrs', 'value' => $stats['not_used_two_years'], 'href' => route('segments.guest-speakers.index', ['not_spoken_in_last' => '2'])])
        @include('segments._metric-card', ['label' => 'Not used 3 yrs', 'value' => $stats['not_used_three_years'], 'href' => route('segments.guest-speakers.index', ['not_spoken_in_last' => '3'])])
        @include('segments._metric-card', ['label' => 'Pending', 'value' => $stats['pending'], 'href' => route('segments.guest-speakers.index', ['status' => 'pending'])])
        @include('segments._metric-card', ['label' => 'Missing contact', 'value' => $stats['missing_contact'], 'href' => route('segments.guest-speakers.index', ['missing_contact' => 'yes'])])
    </div>

    <x-flash-message />

    <x-segments.table
        rows-id="guest-speaker-rows"
        :records="$people"
        route-name="segments.guest-speakers.index"
        resource="{{ $resource }}"
        result-label="guest speakers"
        search-placeholder="Search speakers or events..."
        empty-message="No guest speakers match the current filters."
        :filters="$filters"
        :active-filters="$activeFilters"
        print-title="Guest Speakers"
        print-description="Speaker history, event assignments, usage gaps, preferences, and contact details."
        :print-filters="$activeFilters"
        :available-columns="$availableColumns"
        :selected-columns="$selectedColumns"
        :export-columns="$exportColumns"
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
        bulk-email-url="{{ route('segments.guest-speakers.bulk-emails') }}"
        bulk-export-url="{{ route('segments.guest-speakers.bulk-export') }}"
        bulk-apply-tag-url="{{ route('segments.guest-speakers.bulk-apply-tag') }}"
        bulk-broadcast-url="{{ route('segments.guest-speakers.bulk-broadcast') }}"
        bulk-campaign-url="{{ route('segments.guest-speakers.bulk-campaign') }}"
        :campaign-enrollment-campaigns="$campaignEnrollmentCampaigns"
        :campaign-enrollment-callers="$campaignEnrollmentCallers"
        :bulk-tag-options="$tagOptions"
        filter-drawer-url="{{ route('segments.guest-speakers.filters', request()->query()) }}"
        create-url="{{ route('people.create', ['profile' => 'guest_speaker']) }}"
        create-drawer-url="{{ route('people.drawer.create', ['profile' => 'guest_speaker']) }}"
        create-drawer-key="people.create.guest_speaker"
        loading-label="guest speakers"
    >
        @foreach ($people as $person)
            @include('segments.guest-speakers._row', ['person' => $person])
        @endforeach
    </x-segments.table>
</x-segment-page>
