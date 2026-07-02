<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-white">Events</h2>
                <p class="mt-1 text-xs text-slate-300">Dense event directory for conferences, camps, services, tour stops, and attendance.</p>
            </div>
            <a href="{{ route('events.create') }}" class="crm-button-primary gap-2"><x-lucide-calendar-plus class="h-4 w-4" /><span>New Event</span></a>
        </div>
    </x-slot>

    @php
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['type'] !== '' ? 'Type: '.str($filters['type'])->replace('_', ' ')->title() : null,
            $filters['season'] !== '' ? 'Season: '.$filters['season'] : null,
            $filters['timing'] !== '' ? 'Timing: '.str($filters['timing'])->title() : null,
            $filters['has_location'] === 'yes' ? 'Has location' : null,
            $filters['has_location'] === 'no' ? 'Missing location' : null,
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
                <tr class="hover:bg-sky-50/40" data-row-id="{{ $event->id }}" data-name="{{ $event->name }}" data-primary="{{ str($event->type)->replace('_', ' ')->title() }}" data-secondary="{{ $event->location }}" data-url="{{ route('events.show', $event) }}">
                    @foreach ($selectedColumns as $key)
                        @switch($key)
                            @case('name')<td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('events.show', $event) }}" class="hover:text-sky-700">{{ $event->name }}</a></td>@break
                            @case('type')<td>{{ str($event->type)->replace('_', ' ')->title() }}</td>@break
                            @case('starts_at')<td>{{ $event->starts_at?->format('M j, Y') ?: 'N/A' }}</td>@break
                            @case('season')<td>{{ $event->season ?: 'N/A' }}</td>@break
                            @case('location')<td>{{ $event->location ?: 'N/A' }}</td>@break
                            @case('attendances_count')<td>{{ $event->attendances_count }}</td>@break
                            @case('updated_at')<td>{{ $event->updated_at?->format('M j, Y') }}</td>@break
                        @endswitch
                    @endforeach
                </tr>
            @endforeach

            <x-slot name="empty">No events match the current filters.</x-slot>

            <x-slot name="filtersDrawer">
                <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, type, season, or location"></div>
                <div><x-input-label for="type" :value="'Type'" /><select id="type" name="type" class="crm-select-dense mt-1"><option value="">All types</option>@foreach ($types as $type)<option value="{{ $type }}" @selected($filters['type'] === $type)>{{ str($type)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
                <div><x-input-label for="season" :value="'Season'" /><select id="season" name="season" class="crm-select-dense mt-1"><option value="">All seasons</option>@foreach ($seasons as $season)<option value="{{ $season }}" @selected($filters['season'] === $season)>{{ $season }}</option>@endforeach</select></div>
                <div><x-input-label for="timing" :value="'Timing'" /><select id="timing" name="timing" class="crm-select-dense mt-1"><option value="">All events</option><option value="upcoming" @selected($filters['timing'] === 'upcoming')>Upcoming</option><option value="past" @selected($filters['timing'] === 'past')>Past</option></select></div>
                <div><x-input-label for="has_location" :value="'Location'" /><select id="has_location" name="has_location" class="crm-select-dense mt-1"><option value="">All events</option><option value="yes" @selected($filters['has_location'] === 'yes')>Has location</option><option value="no" @selected($filters['has_location'] === 'no')>Missing location</option></select></div>
            </x-slot>
        </x-power-table>
    </div>
</x-app-layout>
