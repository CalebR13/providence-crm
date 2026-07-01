<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-white">Churches</h2>
                <p class="mt-1 text-xs text-slate-300">Dense organization directory for outreach and reporting.</p>
            </div>
            <a href="{{ route('churches.create') }}" class="crm-button-primary">Add church</a>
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
        $visibleColumnCount = count($selectedColumns) + 3;
    @endphp

    <div class="crm-shell crm-table-shell">
        <x-flash-message />

        <section
            x-data='powerTable({ rowsId: "church-rows", initialNextUrl: @json($churches->nextPageUrl()), resource: "churches", createUrl: @json(route('churches.create')), initialDensity: @json($density), densityCookieName: @json($densityCookieName) })'
            @keydown.window="handleShortcut($event)"
            :class="densityClass"
            @class(['crm-panel-dense crm-table-panel', 'crm-density-compact' => $density === 'compact'])
        >
            <div class="crm-toolbar">
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                    <div class="relative" @click.outside="viewsOpen = false">
                        <button type="button" class="crm-toolbar-button min-w-52 justify-between" @click="viewsOpen = !viewsOpen"><span class="truncate">{{ $currentView?->name ?? 'All churches' }}</span><span class="text-slate-400">v</span></button>
                        <div x-show="viewsOpen" x-transition class="crm-popover w-80" style="display: none;">
                            <div class="border-b border-slate-200 px-3 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">System views</div>
                            <div class="py-1">@foreach ($systemViews as $view)<a href="{{ $view['url'] }}" class="block px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ $view['name'] }}</a>@endforeach</div>
                            <div class="border-y border-slate-200 px-3 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">My views</div>
                            <div class="max-h-56 overflow-y-auto py-1">
                                @forelse ($savedViews->where('user_id', Auth::id()) as $view)
                                    <a href="{{ route('saved-views.apply', $view) }}" class="flex items-center justify-between gap-3 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"><span class="truncate">{{ $view->name }}</span>@if ($view->is_default)<span class="text-[10px] font-bold uppercase text-sky-700">Default</span>@endif</a>
                                @empty
                                    <p class="px-3 py-2 text-sm text-slate-500">No private views yet.</p>
                                @endforelse
                            </div>
                            <div class="border-y border-slate-200 px-3 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Shared views</div>
                            <div class="max-h-40 overflow-y-auto py-1">@forelse ($savedViews->where('visibility', 'public') as $view)<a href="{{ route('saved-views.apply', $view) }}" class="block px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ $view->name }}</a>@empty<p class="px-3 py-2 text-sm text-slate-500">No shared views yet.</p>@endforelse</div>
                            <form method="POST" action="{{ route('saved-views.store') }}" class="space-y-2 border-t border-slate-200 p-3">
                                @csrf
                                <input type="hidden" name="resource" value="{{ $resource }}">
                                @foreach ($filters as $key => $value)<input type="hidden" name="filters[{{ $key }}]" value="{{ $value }}">@endforeach
                                @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                                <input type="hidden" name="sort[column]" value="{{ $sort['column'] }}"><input type="hidden" name="sort[direction]" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                                <input name="name" class="crm-input-dense" placeholder="Save current view as...">
                                <div class="flex items-center gap-2"><select name="visibility" class="crm-select-dense"><option value="private">Private</option><option value="public">Shared</option></select><button class="crm-button-primary shrink-0" type="submit">Save</button></div>
                                <label class="flex items-center gap-2 text-xs font-medium text-slate-600"><input type="checkbox" name="is_default" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">Make default</label>
                            </form>

                            @if ($currentView)
                                <div class="grid grid-cols-2 gap-2 border-t border-slate-200 p-3">
                                    @if ($currentView->isManageableBy(Auth::user()))
                                        <form method="POST" action="{{ route('saved-views.update', $currentView) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="resource" value="{{ $resource }}"><input type="hidden" name="name" value="{{ $currentView->name }}"><input type="hidden" name="visibility" value="{{ $currentView->visibility }}">
                                            @foreach ($filters as $key => $value)<input type="hidden" name="filters[{{ $key }}]" value="{{ $value }}">@endforeach
                                            @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                                            <input type="hidden" name="sort[column]" value="{{ $sort['column'] }}"><input type="hidden" name="sort[direction]" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                                            <button type="submit" class="crm-toolbar-button w-full justify-center">Update</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('saved-views.default', $currentView) }}">@csrf<button type="submit" class="crm-toolbar-button w-full justify-center">Default</button></form>
                                    <form method="POST" action="{{ route('saved-views.duplicate', $currentView) }}">@csrf<button type="submit" class="crm-toolbar-button w-full justify-center">Duplicate</button></form>
                                    @if ($currentView->isManageableBy(Auth::user()))
                                        <form method="POST" action="{{ route('saved-views.destroy', $currentView) }}" onsubmit="return confirm('Delete this saved view?')">@csrf @method('DELETE')<button type="submit" class="crm-toolbar-button w-full justify-center text-red-700">Delete</button></form>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>

                    <form method="GET" action="{{ route('churches.index') }}" class="relative min-w-64 flex-1 lg:max-w-md">
                        @foreach ($filters as $key => $value)
                            @if ($key !== 'search' && $value !== '')
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                        <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                        <input x-ref="quickSearch" name="search" value="{{ $filters['search'] }}" class="crm-input-dense pl-9" placeholder="Search churches..."><span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">/</span>
                    </form>

                    <button type="button" class="crm-toolbar-button" :class="filtersOpen ? 'crm-toolbar-button-active' : ''" @click="filtersOpen = true">Filters <span class="text-xs text-slate-400">F</span></button>
                    <button type="button" class="crm-toolbar-button" :class="columnsOpen ? 'crm-toolbar-button-active' : ''" @click="columnsOpen = !columnsOpen">Columns <span class="text-xs text-slate-400">C</span></button>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-sm text-slate-500">
                    <span>{{ $churches->total() }} churches</span>
                    <div class="relative" @click.outside="settingsOpen = false">
                        <button type="button" class="crm-toolbar-button px-2" :class="settingsOpen ? 'crm-toolbar-button-active' : ''" @click="settingsOpen = !settingsOpen; viewsOpen = false; columnsOpen = false" aria-label="Table settings" :aria-expanded="settingsOpen.toString()">
                            <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" aria-hidden="true"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.38a2 2 0 0 0-.73-2.73l-.15-.09a2 2 0 0 1-1-1.74v-.51a2 2 0 0 1 1-1.72l.15-.1a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" /><circle cx="12" cy="12" r="3" /></svg>
                        </button>

                        <div x-show="settingsOpen" x-transition class="crm-popover right-0 w-64 p-3 text-left" style="display: none;">
                            <div class="space-y-3">
                                <div>
                                    <p class="mb-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Density</p>
                                    <div class="grid grid-cols-2 gap-2"><button type="button" class="crm-toolbar-button justify-center" :class="density === 'compact' ? 'crm-toolbar-button-active' : ''" @click="setDensity('compact')">Compact</button><button type="button" class="crm-toolbar-button justify-center" :class="density === 'comfortable' ? 'crm-toolbar-button-active' : ''" @click="setDensity('comfortable')">Comfortable</button></div>
                                </div>

                                <form method="GET" action="{{ route('churches.index') }}" class="space-y-2">
                                    @foreach ($filters as $key => $value)
                                        @if ($value !== '')
                                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                        @endif
                                    @endforeach
                                    @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                                    <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}">
                                    <label class="block text-xs font-semibold uppercase tracking-[0.14em] text-slate-500" for="churches-per-page">Rows per page</label>
                                    <select id="churches-per-page" name="per_page" class="crm-select-dense" onchange="this.form.submit()">@foreach ($perPageOptions as $option)<option value="{{ $option }}" @selected($perPage === $option)>{{ $option }}</option>@endforeach</select>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @if ($activeFilters->isNotEmpty())
                <div class="flex gap-2 overflow-x-auto border-b border-slate-200 bg-slate-50 px-3 py-2">@foreach ($activeFilters as $filter)<span class="crm-chip shrink-0">{{ $filter }}</span>@endforeach<a href="{{ route('churches.index', ['per_page' => $perPage, 'columns' => $selectedColumns, 'sort' => $sort['column'], 'direction' => $sort['direction']]) }}" class="crm-chip shrink-0 hover:bg-white">Clear</a></div>
            @endif

            <div x-show="selectedRows.length > 0" x-transition class="flex items-center justify-between gap-3 border-b border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-900" style="display: none;"><span><strong x-text="selectedRows.length"></strong> selected</span><div class="flex items-center gap-2"><button type="button" class="font-semibold" @click="copySelectedEmails()">Copy emails</button><button type="button" class="font-semibold" @click="clearSelection()">Clear</button></div></div>

            <div class="crm-table-region relative">
                <div x-show="columnsOpen" x-transition @click.outside="columnsOpen = false" class="crm-popover right-3 top-2 w-72" style="display: none;">
                    <form method="GET" action="{{ route('churches.index') }}" class="p-3">
                        @foreach ($filters as $key => $value)
                            @if ($value !== '')
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                        <div class="mb-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Visible columns</div>
                        <div class="max-h-80 space-y-1 overflow-y-auto">@foreach ($availableColumns as $key => $label)<label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"><input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, $selectedColumns, true)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">{{ $label }}</label>@endforeach</div>
                        <button class="mt-3 w-full justify-center crm-button-primary" type="submit">Apply columns</button>
                    </form>
                </div>

                <div x-ref="scrollContainer" class="crm-table-wrap">
                    <table class="crm-data-table w-full">
                        <thead>
                            <tr>
                                <th class="w-10"><input type="checkbox" @change="toggleVisibleRows($event)" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"></th>
                                @foreach ($selectedColumns as $key)
                                    @php
                                        $label = $availableColumns[$key];
                                        $isSorted = $sort['column'] === $key;
                                        $nextDirection = $isSorted && $sort['direction'] === 'asc' ? 'desc' : 'asc';
                                        $sortUrl = route('churches.index', array_merge(request()->except('page'), ['sort' => $key, 'direction' => $nextDirection]));
                                    @endphp
                                    <th @class(['crm-sticky-col' => $key === 'name'])>
                                        @if (array_key_exists($key, $sortableColumns))
                                            <a href="{{ $sortUrl }}" class="inline-flex items-center gap-1 hover:text-slate-900">
                                                {{ $label }}
                                                @if ($isSorted)
                                                    <x-sort-direction-icon :direction="$sort['direction']" />
                                                @endif
                                            </a>
                                        @else
                                            {{ $label }}
                                        @endif
                                    </th>
                                @endforeach
                                <th class="crm-sticky-action w-28">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="church-rows">
                            @forelse ($churches as $church)
                                <tr class="hover:bg-sky-50/40" data-row-id="{{ $church->id }}" data-email="{{ $church->email }}" data-name="{{ $church->display_name }}" data-primary="{{ $church->pastor ?: 'No pastor' }}" data-secondary="{{ collect([$church->address_city, $church->address_state])->filter()->join(', ') }}" data-phone="{{ $church->phone }}" data-url="{{ route('churches.show', $church) }}">
                                    <td><input type="checkbox" value="{{ $church->id }}" x-model="selectedRows" class="row-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></td>
                                    @foreach ($selectedColumns as $key)
                                        @switch($key)
                                            @case('name')<td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('churches.show', $church) }}" class="hover:text-sky-700">{{ $church->display_name }}</a></td>@break
                                            @case('pastor')<td>{{ $church->pastor ?: 'N/A' }}</td>@break
                                            @case('location')<td>{{ collect([$church->address_city, $church->address_state])->filter()->join(', ') ?: 'N/A' }}</td>@break
                                            @case('email')<td>{{ $church->email ?: 'No email' }}</td>@break
                                            @case('phone')<td>{{ $church->phone ?: 'No phone' }}</td>@break
                                            @case('christian_school')<td>{{ $church->has_christian_school ? 'Yes' : 'No' }}</td>@break
                                            @case('home_people_count')<td>{{ $church->home_people_count }}</td>@break
                                            @case('updated_at')<td>{{ $church->updated_at?->format('M j, Y') }}</td>@break
                                        @endswitch
                                    @endforeach
                                    <td class="crm-sticky-action"><button type="button" class="font-semibold text-sky-700" @click="openPreview($el.closest('tr'))">Preview</button><a href="{{ route('churches.show', $church) }}" class="ml-2 font-semibold text-slate-700">Open</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ $visibleColumnCount }}" class="px-4 py-8 text-center text-sm text-slate-500">No churches match the current filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                    <div id="church-rows-pagination" data-next-url="{{ $churches->nextPageUrl() }}"></div><div x-ref="sentinel" class="h-8"></div><div x-show="loading" class="border-t border-slate-200 bg-slate-50 px-4 py-3 text-center text-sm font-medium text-slate-600" style="display: none;">Loading more churches...</div><div x-show="error" class="border-t border-red-200 bg-red-50 px-4 py-3 text-center text-sm font-medium text-red-700" style="display: none;">Could not load more churches. <button type="button" @click="loadMore()" class="font-semibold underline">Retry</button></div>
                </div>
            </div>

            <div x-show="filtersOpen" x-transition.opacity class="fixed inset-0 z-40 bg-slate-950/30" style="display: none;" @click="filtersOpen = false"></div>
            <aside x-show="filtersOpen" x-transition class="crm-drawer" style="display: none;">
                <form method="GET" action="{{ route('churches.index') }}" class="flex min-h-full flex-col">
                    @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                    <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                    <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3"><div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Filters</p><h3 class="text-lg font-semibold text-slate-950">Church directory</h3></div><button type="button" class="crm-toolbar-button" @click="filtersOpen = false">Esc</button></div>
                    <div class="grid flex-1 gap-4 overflow-y-auto p-4 sm:grid-cols-2">
                        <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, pastor, city, state, email, or phone"></div>
                        <div><x-input-label for="state" :value="'State'" /><select id="state" name="state" class="crm-select-dense mt-1"><option value="">All states</option>@foreach ($states as $state)<option value="{{ $state }}" @selected($filters['state'] === $state)>{{ $state }}</option>@endforeach</select></div>
                        <div><x-input-label for="city" :value="'City'" /><select id="city" name="city" class="crm-select-dense mt-1"><option value="">All cities</option>@foreach ($cities as $city)<option value="{{ $city }}" @selected($filters['city'] === $city)>{{ $city }}</option>@endforeach</select></div>
                        <div><x-input-label for="has_christian_school" :value="'Christian School'" /><select id="has_christian_school" name="has_christian_school" class="crm-select-dense mt-1"><option value="">All churches</option><option value="yes" @selected($filters['has_christian_school'] === 'yes')>Has Christian school</option><option value="no" @selected($filters['has_christian_school'] === 'no')>No Christian school</option></select></div>
                        <div><x-input-label for="has_pastor" :value="'Pastor'" /><select id="has_pastor" name="has_pastor" class="crm-select-dense mt-1"><option value="">All churches</option><option value="yes" @selected($filters['has_pastor'] === 'yes')>Has pastor</option><option value="no" @selected($filters['has_pastor'] === 'no')>Missing pastor</option></select></div>
                        <div><x-input-label for="has_people" :value="'Linked People'" /><select id="has_people" name="has_people" class="crm-select-dense mt-1"><option value="">All churches</option><option value="yes" @selected($filters['has_people'] === 'yes')>Has home church people</option><option value="no" @selected($filters['has_people'] === 'no')>No home church people</option></select></div>
                    </div>
                    <div class="flex items-center justify-between border-t border-slate-200 p-4"><a href="{{ route('churches.index', ['per_page' => $perPage, 'columns' => $selectedColumns]) }}" class="text-sm font-semibold text-slate-600">Clear filters</a><button class="crm-button-primary" type="submit">Apply filters</button></div>
                </form>
            </aside>

            <aside x-show="previewOpen" x-transition class="crm-drawer max-w-md" style="display: none;"><div class="flex items-center justify-between border-b border-slate-200 px-4 py-3"><div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Preview</p><h3 class="text-lg font-semibold text-slate-950" x-text="preview.name"></h3></div><button type="button" class="crm-toolbar-button" @click="previewOpen = false">Esc</button></div><div class="space-y-4 p-4 text-sm text-slate-700"><div><p class="text-xs font-semibold uppercase text-slate-400">Pastor</p><p x-text="preview.primary || 'N/A'"></p></div><div><p class="text-xs font-semibold uppercase text-slate-400">Location</p><p x-text="preview.secondary || 'N/A'"></p></div><div><p class="text-xs font-semibold uppercase text-slate-400">Email</p><p x-text="preview.email || 'No email'"></p></div><div><p class="text-xs font-semibold uppercase text-slate-400">Phone</p><p x-text="preview.phone || 'No phone'"></p></div><a :href="preview.url" class="crm-button-primary">Open full record</a></div></aside>
        </section>
    </div>
</x-app-layout>
