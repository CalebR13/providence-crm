<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-white">Events</h2>
                <p class="mt-1 text-xs text-slate-300">Recurring ministry events with yearly attendance history.</p>
            </div>
            <a href="{{ route('events.create') }}" class="crm-button-primary gap-2"><x-lucide-calendar-plus class="h-4 w-4" /><span>New Event</span></a>
        </div>
    </x-slot>

    @php
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['type'] !== '' ? 'Type: '.str($filters['type'])->replace('_', ' ')->title() : null,
            $filters['target_audience'] !== '' ? 'Audience: '.str($filters['target_audience'])->replace('_', ' ')->title() : null,
            $filters['year'] !== '' ? 'Year: '.$filters['year'] : null,
            $filters['timing'] !== '' ? 'Timing: '.str($filters['timing'])->title() : null,
            $filters['active'] === 'yes' ? 'Active' : null,
            $filters['active'] === 'no' ? 'Inactive' : null,
        ])->filter()->values();
    @endphp

    <div class="crm-shell crm-table-shell">
        <x-flash-message />

        <x-power-table
            rows-id="event-rows"
            resource="events"
            route-name="events.index"
            :paginator="$events"
            result-label="events"
            all-label="All events"
            search-placeholder="Search events..."
            :filters="$filters"
            :active-filters="$activeFilters"
            :available-columns="$availableColumns"
            :selected-columns="$selectedColumns"
            :sortable-columns="$sortableColumns"
            :sort="$sort"
            :per-page="$perPage"
            :per-page-options="$perPageOptions"
            :per-page-cookie-name="$perPageCookieName"
            :preference-cookie-scope="$preferenceCookieScope"
            :density="$density"
            :density-cookie-name="$densityCookieName"
            :saved-views="$savedViews"
            :current-view="$currentView"
            :system-views="$systemViews"
            :create-url="route('events.create')"
            filter-heading="Event directory"
        >
            @foreach ($events as $event)
                <tr class="hover:bg-sky-50/40" data-row-id="{{ $event->id }}" data-name="{{ $event->name }}" data-primary="{{ str($event->type)->replace('_', ' ')->title() }}" data-secondary="{{ $event->default_location }}" data-url="{{ route('events.show', $event) }}">
                    @foreach ($selectedColumns as $key)
                        @switch($key)
                            @case('name')<td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('events.show', $event) }}" class="hover:text-sky-700">{{ $event->name }}</a></td>@break
                            @case('type')<td>{{ str($event->type)->replace('_', ' ')->title() }}</td>@break
                            @case('target_audience')<td>{{ $event->target_audience ? str($event->target_audience)->replace('_', ' ')->title() : 'N/A' }}</td>@break
                            @case('years_count')<td>{{ $event->years_count }}</td>@break
                            @case('year_attendances_count')<td>{{ $event->year_attendances_count }}</td>@break
                            @case('active')<td>{{ $event->active ? 'Yes' : 'No' }}</td>@break
                            @case('updated_at')<td>{{ $event->updated_at?->format('M j, Y') }}</td>@break
                        @endswitch
                    @endforeach
                </tr>
            @endforeach

            <x-slot name="empty">No events match the current filters.</x-slot>

            <x-slot name="filtersDrawer">
                <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, audience, year, or location"></div>
                <div><x-input-label for="type" :value="'Type'" /><select id="type" name="type" class="crm-select-dense mt-1"><option value="">All types</option>@foreach ($types as $type)<option value="{{ $type }}" @selected($filters['type'] === $type)>{{ str($type)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
                <div><x-input-label for="target_audience" :value="'Audience'" /><select id="target_audience" name="target_audience" class="crm-select-dense mt-1"><option value="">All audiences</option>@foreach ($targetAudiences as $audience)<option value="{{ $audience }}" @selected($filters['target_audience'] === $audience)>{{ str($audience)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
                <div><x-input-label for="year" :value="'Year'" /><select id="year" name="year" class="crm-select-dense mt-1"><option value="">All years</option>@foreach ($years as $year)<option value="{{ $year }}" @selected((string) $filters['year'] === (string) $year)>{{ $year }}</option>@endforeach</select></div>
                <div><x-input-label for="timing" :value="'Timing'" /><select id="timing" name="timing" class="crm-select-dense mt-1"><option value="">All events</option><option value="upcoming" @selected($filters['timing'] === 'upcoming')>Upcoming</option><option value="past" @selected($filters['timing'] === 'past')>Past</option></select></div>
                <div><x-input-label for="active" :value="'Active'" /><select id="active" name="active" class="crm-select-dense mt-1"><option value="">All events</option><option value="yes" @selected($filters['active'] === 'yes')>Active</option><option value="no" @selected($filters['active'] === 'no')>Inactive</option></select></div>
            </x-slot>
        </x-power-table>
    </div>
</x-app-layout>
