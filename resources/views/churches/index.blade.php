<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-white">Churches</h2>
                <p class="mt-1 text-xs text-slate-300">Dense organization directory for outreach and reporting.</p>
            </div>
            @can(App\Support\PermissionCatalog::CHURCHES_EDIT)<x-new-record-button :href="route('churches.create')" type="church" />@endcan
        </div>
    </x-slot>

    @php
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['state'] !== '' ? 'State: '.$filters['state'] : null,
            $filters['city'] !== '' ? 'City: '.$filters['city'] : null,
            $filters['has_christian_school'] === 'yes' ? 'Has Christian school' : null,
            $filters['has_christian_school'] === 'no' ? 'No Christian school' : null,
            $filters['has_pastor'] === 'yes' ? 'Has pastor' : null,
            $filters['has_pastor'] === 'no' ? 'Missing pastor' : null,
            $filters['has_people'] === 'yes' ? 'Has linked people' : null,
            $filters['has_people'] === 'no' ? 'No linked people' : null,
        ])->filter()->values();
    @endphp

    <div class="crm-shell crm-table-shell">
        <x-flash-message />

        <x-power-table
            rows-id="church-rows"
            resource="churches"
            route-name="churches.index"
            :paginator="$churches"
            result-label="churches"
            all-label="All churches"
            search-placeholder="Search churches..."
            :filters="$filters"
            :active-filters="$activeFilters"
            print-title="Churches"
            print-description="Dense organization directory for outreach and reporting."
            :print-filters="$activeFilters"
            :available-columns="$availableColumns"
            :selected-columns="$selectedColumns"
            :export-columns="$exportColumns"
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
            :create-url="auth()->user()->can(App\Support\PermissionCatalog::CHURCHES_EDIT) ? route('churches.create') : ''"
            :create-drawer-url="auth()->user()->can(App\Support\PermissionCatalog::CHURCHES_EDIT) ? route('churches.drawer.create') : ''"
            create-drawer-key="churches.create"
            :bulk-email-url="route('churches.bulk-emails')"
            :bulk-export-url="route('churches.bulk-export')"
            filter-heading="Church directory"
            selectable
        >
            @foreach ($churches as $church)
                <tr class="hover:bg-sky-50/40" data-row-id="{{ $church->id }}" data-email="{{ $church->email }}" data-name="{{ $church->shortened_name }}" data-primary="{{ $church->seniorPastor?->full_name ?: ($church->pastor ? 'Unlinked: '.$church->pastor : 'No pastor') }}" data-secondary="{{ collect([$church->address_city, $church->address_state])->filter()->join(', ') }}" data-phone="{{ $church->formatted_phone }}" data-url="{{ route('churches.show', $church) }}">
                    <td><input type="checkbox" value="{{ $church->id }}" :checked="isRowSelected('{{ $church->id }}')" @click="toggleRow('{{ $church->id }}', $event.target.checked, $event)" class="row-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></td>
                    @foreach ($selectedColumns as $key)
                        @switch($key)
                            @case('name')<td class="crm-sticky-col font-semibold text-slate-950" title="{{ $church->display_name }}"><a href="{{ route('churches.show', $church) }}" hx-get="{{ route('churches.drawer', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $church->id }}" class="hover:text-sky-700">{{ $church->shortened_name }}</a></td>@break
                            @case('pastor')
                                <td>
                                    @if ($church->seniorPastor)
                                        <a href="{{ route('people.show', $church->seniorPastor) }}" hx-get="{{ route('people.drawer', $church->seniorPastor) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $church->seniorPastor->id }}" class="font-medium text-sky-700 hover:text-sky-800">{{ $church->seniorPastor->full_name }}</a>
                                    @elseif ($church->pastor)
                                        <span class="text-amber-700">Unlinked: {{ $church->pastor }}</span>
                                    @else
                                        <span class="text-slate-400">N/A</span>
                                    @endif
                                </td>
                            @break
                            @case('location')<td>{{ collect([$church->address_city, $church->address_state])->filter()->join(', ') ?: 'N/A' }}</td>@break
                            @case('email')<td>{{ $church->email ?: 'No email' }}</td>@break
                            @case('phone')<td>{{ $church->formatted_phone ?: 'No phone' }}</td>@break
                            @case('christian_school')<td>{{ $church->has_christian_school ? 'Yes' : 'No' }}</td>@break
                            @case('home_people_count')<td>{{ $church->home_people_count }}</td>@break
                            @case('updated_at')<td>{{ $church->updated_at?->format('M j, Y') }}</td>@break
                        @endswitch
                    @endforeach
                </tr>
            @endforeach

            <x-slot name="empty">No churches match the current filters.</x-slot>

            <x-slot name="filtersDrawer">
                <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, pastor, city, state, email, or phone"></div>
                <div><x-input-label for="state" :value="'State'" /><select id="state" name="state" class="crm-select-dense mt-1"><option value="">All states</option>@foreach ($states as $state)<option value="{{ $state }}" @selected($filters['state'] === $state)>{{ $state }}</option>@endforeach</select></div>
                <div><x-input-label for="city" :value="'City'" /><select id="city" name="city" class="crm-select-dense mt-1"><option value="">All cities</option>@foreach ($cities as $city)<option value="{{ $city }}" @selected($filters['city'] === $city)>{{ $city }}</option>@endforeach</select></div>
                <div><x-input-label for="has_christian_school" :value="'Christian School'" /><select id="has_christian_school" name="has_christian_school" class="crm-select-dense mt-1"><option value="">All churches</option><option value="yes" @selected($filters['has_christian_school'] === 'yes')>Has Christian school</option><option value="no" @selected($filters['has_christian_school'] === 'no')>No Christian school</option></select></div>
                <div><x-input-label for="has_pastor" :value="'Pastor'" /><select id="has_pastor" name="has_pastor" class="crm-select-dense mt-1"><option value="">All churches</option><option value="yes" @selected($filters['has_pastor'] === 'yes')>Has pastor</option><option value="no" @selected($filters['has_pastor'] === 'no')>Missing pastor</option></select></div>
                <div><x-input-label for="has_people" :value="'Linked People'" /><select id="has_people" name="has_people" class="crm-select-dense mt-1"><option value="">All churches</option><option value="yes" @selected($filters['has_people'] === 'yes')>Has linked people</option><option value="no" @selected($filters['has_people'] === 'no')>No linked people</option></select></div>
            </x-slot>
        </x-power-table>
    </div>
</x-app-layout>
