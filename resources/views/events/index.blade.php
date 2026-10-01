<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-white">Events</h2>
                <p class="mt-1 text-xs text-slate-300">Dated event occurrences for registration, attendance, and follow-up.</p>
            </div>
            @can(App\Support\PermissionCatalog::EVENTS_EDIT)
                <a href="{{ route('events.create') }}" hx-get="{{ route('events.drawer.create') }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="events.create" class="crm-button-primary gap-2"><x-lucide-calendar-plus class="h-4 w-4" /><span>New Event</span></a>
            @endcan
        </div>
    </x-slot>

    @php
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['type'] !== '' ? 'Type: '.str($filters['type'])->replace('_', ' ')->title() : null,
            $filters['target_audience'] !== '' ? 'Audience: '.str($filters['target_audience'])->replace('_', ' ')->title() : null,
            $filters['year'] !== '' ? 'Year: '.$filters['year'] : null,
            $filters['status'] !== '' ? 'Status: '.str($filters['status'])->replace('_', ' ')->title() : null,
            $filters['timing'] !== '' ? 'Timing: '.str($filters['timing'])->title() : null,
        ])->filter()->values();
    @endphp

    <div class="crm-shell crm-table-shell">
        <x-flash-message />

        <x-power-table
            rows-id="event-rows"
            resource="events"
            route-name="events.index"
            :paginator="$eventYears"
            result-label="events"
            all-label="All events"
            search-placeholder="Search events..."
            :filters="$filters"
            :active-filters="$activeFilters"
            print-title="Events"
            print-description="Dated event occurrences for registration, attendance, and follow-up."
            :print-filters="$activeFilters"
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
            :create-url="auth()->user()->can(App\Support\PermissionCatalog::EVENTS_EDIT) ? route('events.create') : ''"
            :create-drawer-url="auth()->user()->can(App\Support\PermissionCatalog::EVENTS_EDIT) ? route('events.drawer.create') : ''"
            create-drawer-key="events.create"
            filter-heading="Event directory"
        >
            @foreach ($eventYears as $eventYear)
                <tr class="hover:bg-sky-50/40" data-row-id="{{ $eventYear->id }}" data-name="{{ $eventYear->display_name }}" data-primary="{{ $eventYear->year }}" data-secondary="{{ $eventYear->event->name }}" data-url="{{ route('events.show', $eventYear) }}">
                    @foreach ($selectedColumns as $key)
                        @switch($key)
                            @case('name')<td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('events.show', $eventYear) }}" class="hover:text-sky-700">{{ $eventYear->display_name }}</a></td>@break
                            @case('year')<td>{{ $eventYear->year }}</td>@break
                            @case('starts_at')<td>{{ \App\Support\LocalDateTime::formatStoredDate($eventYear->starts_at) ?: 'N/A' }}</td>@break
                            @case('ends_at')<td>{{ \App\Support\LocalDateTime::formatStoredDate($eventYear->ends_at) ?: 'N/A' }}</td>@break
                            @case('status')<td>{{ str($eventYear->status)->replace('_', ' ')->title() }}</td>@break
                            @case('target_audience')<td>{{ $eventYear->event->target_audience ? str($eventYear->event->target_audience)->replace('_', ' ')->title() : 'N/A' }}</td>@break
                            @case('location')<td>{{ $eventYear->location ?: $eventYear->event->default_location ?: 'N/A' }}</td>@break
                            @case('speakers')
                                <td>
                                    <div class="flex max-w-sm flex-wrap gap-1.5">
                                        @forelse ($eventYear->speakers as $speaker)
                                            @php
                                                $speakerPillClasses = match ($speaker->status) {
                                                    'confirmed' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
                                                    'pending' => 'border-amber-200 bg-amber-50 text-amber-800',
                                                    default => 'border-slate-200 bg-slate-50 text-slate-500',
                                                };
                                            @endphp
                                            <span class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-semibold {{ $speakerPillClasses }}">
                                                <span>{{ $speaker->person?->full_name ?? 'N/A' }}</span>
                                                <span class="text-[10px] uppercase tracking-[0.12em] opacity-70">{{ str($speaker->status)->replace('_', ' ')->title() }}</span>
                                            </span>
                                        @empty
                                            <span class="text-slate-400">N/A</span>
                                        @endforelse
                                    </div>
                                </td>
                                @break
                            @case('registered_count')<td>{{ $eventYear->registered_count ?? 0 }}</td>@break
                            @case('attended_count')<td>{{ $eventYear->attended_count ?? 0 }}</td>@break
                            @case('churches_count')<td>{{ $eventYear->churches_count }}</td>@break
                            @case('updated_at')<td>{{ $eventYear->updated_at?->format('M j, Y') }}</td>@break
                        @endswitch
                    @endforeach
                </tr>
            @endforeach

            <x-slot name="empty">No event occurrences match the current filters.</x-slot>

            <x-slot name="filtersDrawer">
                <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, audience, year, or location"></div>
                <div><x-input-label for="type" :value="'Type'" /><select id="type" name="type" class="crm-select-dense mt-1"><option value="">All types</option>@foreach ($types as $type)<option value="{{ $type }}" @selected($filters['type'] === $type)>{{ str($type)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
                <div><x-input-label for="target_audience" :value="'Audience'" /><select id="target_audience" name="target_audience" class="crm-select-dense mt-1"><option value="">All audiences</option>@foreach ($targetAudiences as $audience)<option value="{{ $audience }}" @selected($filters['target_audience'] === $audience)>{{ str($audience)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
                <div><x-input-label for="year" :value="'Year'" /><select id="year" name="year" class="crm-select-dense mt-1"><option value="">All years</option>@foreach ($years as $year)<option value="{{ $year }}" @selected((string) $filters['year'] === (string) $year)>{{ $year }}</option>@endforeach</select></div>
                <div><x-input-label for="status" :value="'Status'" /><select id="status" name="status" class="crm-select-dense mt-1"><option value="">All statuses</option>@foreach ($statuses as $status)<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
                <div><x-input-label for="timing" :value="'Timing'" /><select id="timing" name="timing" class="crm-select-dense mt-1"><option value="">All events</option><option value="upcoming" @selected($filters['timing'] === 'upcoming')>Upcoming</option><option value="past" @selected($filters['timing'] === 'past')>Past</option></select></div>
            </x-slot>
        </x-power-table>
    </div>
</x-app-layout>
