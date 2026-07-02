<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-white">People</h2>
                <p class="mt-1 text-xs text-slate-300">Dense contact directory for filtering, scanning, and follow-up.</p>
            </div>
            <x-new-record-button :href="route('people.create')" />
        </div>
    </x-slot>

    @php
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['relationship_status'] !== '' ? 'Status: '.str($filters['relationship_status'])->replace('_', ' ')->title() : null,
            $filters['interest_level'] !== '' ? 'Interest: '.$filters['interest_level'] : null,
            $filters['ministry_role'] !== '' ? 'Role: '.($ministryRoleOptions[$filters['ministry_role']] ?? $filters['ministry_role']) : null,
            $filters['home_church_id'] !== '' ? 'Home: '.optional($selectedChurches->get((int) $filters['home_church_id']))->display_name : null,
            $filters['recruited_church_id'] !== '' ? 'Recruited: '.optional($selectedChurches->get((int) $filters['recruited_church_id']))->display_name : null,
            $filters['hs_grad_year'] !== '' ? 'HS: '.$filters['hs_grad_year'] : null,
            $filters['pbc_grad_year'] !== '' ? 'PBC: '.$filters['pbc_grad_year'] : null,
            $filters['origin'] !== '' ? 'Origin: '.str($filters['origin'])->replace('_', ' ')->title() : null,
            $filters['has_email'] === 'yes' ? 'Has email' : null,
            $filters['has_email'] === 'no' ? 'Missing email' : null,
            $filters['has_phone'] === 'yes' ? 'Has phone' : null,
            $filters['has_phone'] === 'no' ? 'Missing phone' : null,
        ])->filter()->values();
        $visibleColumnCount = count($selectedColumns) + 1;
    @endphp

    <div class="crm-shell crm-table-shell">
        <x-flash-message />

        <section
            x-data='powerTable({ rowsId: "people-rows", initialNextUrl: @json($people->nextPageUrl()), resource: "people", createUrl: @json(route('people.create')), createDrawerUrl: @json(route('people.drawer.create')), createDrawerKey: "people.create", initialDensity: @json($density), densityCookieName: @json($densityCookieName), perPageCookieName: @json($perPageCookieName), preferenceCookieScope: @json($preferenceCookieScope), initialTotal: @json($people->total()), initialFrom: @json($people->firstItem() ?? 0), initialTo: @json($people->lastItem() ?? 0), resultLabel: "people", bulkEmailUrl: @json(route('people.bulk-emails')), bulkFilters: @json($filters) })'
            x-effect="syncBulkCheckbox(selectionCount())"
            @keydown.window="handleShortcut($event)"
            data-density="{{ $density }}"
            :data-density="density"
            class="crm-panel-dense crm-table-panel"
        >
            <div class="crm-toolbar">
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                    <div class="relative" @click.outside="viewsOpen = false">
                        <button type="button" class="crm-toolbar-button min-w-52 justify-between" @click="viewsOpen = !viewsOpen">
                            <span class="truncate">{{ $currentView?->name ?? 'All people' }}</span>
                            <span class="text-slate-400">v</span>
                        </button>

                        <div x-show="viewsOpen" x-transition class="crm-popover w-80" style="display: none;">
                            <div class="border-b border-slate-200 px-3 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">System views</div>
                            <div class="py-1">
                                @foreach ($systemViews as $view)
                                    <a href="{{ $view['url'] }}" class="block px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ $view['name'] }}</a>
                                @endforeach
                            </div>

                            <div class="border-y border-slate-200 px-3 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">My views</div>
                            <div class="max-h-56 overflow-y-auto py-1">
                                @forelse ($savedViews->where('user_id', Auth::id()) as $view)
                                    <a href="{{ route('saved-views.apply', $view) }}" class="flex items-center justify-between gap-3 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                        <span class="truncate">{{ $view->name }}</span>
                                        @if ($view->is_default)
                                            <span class="text-[10px] font-bold uppercase text-sky-700">Default</span>
                                        @endif
                                    </a>
                                @empty
                                    <p class="px-3 py-2 text-sm text-slate-500">No private views yet.</p>
                                @endforelse
                            </div>

                            <div class="border-y border-slate-200 px-3 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Shared views</div>
                            <div class="max-h-40 overflow-y-auto py-1">
                                @forelse ($savedViews->where('visibility', 'public') as $view)
                                    <a href="{{ route('saved-views.apply', $view) }}" class="block px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ $view->name }}</a>
                                @empty
                                    <p class="px-3 py-2 text-sm text-slate-500">No shared views yet.</p>
                                @endforelse
                            </div>

                            <form method="POST" action="{{ route('saved-views.store') }}" class="space-y-2 border-t border-slate-200 p-3">
                                @csrf
                                <input type="hidden" name="resource" value="{{ $resource }}">
                                @foreach ($filters as $key => $value)
                                    <input type="hidden" name="filters[{{ $key }}]" value="{{ $value }}">
                                @endforeach
                                @foreach ($selectedColumns as $column)
                                    <input type="hidden" name="columns[]" value="{{ $column }}">
                                @endforeach
                                <input type="hidden" name="sort[column]" value="{{ $sort['column'] }}">
                                <input type="hidden" name="sort[direction]" value="{{ $sort['direction'] }}">
                                <input type="hidden" name="per_page" value="{{ $perPage }}">
                                <input name="name" class="crm-input-dense" placeholder="Save current view as...">
                                <div class="flex items-center gap-2">
                                    <select name="visibility" class="crm-select-dense">
                                        <option value="private">Private</option>
                                        <option value="public">Shared</option>
                                    </select>
                                    <button class="crm-button-primary shrink-0" type="submit">Save</button>
                                </div>
                                <label class="flex items-center gap-2 text-xs font-medium text-slate-600">
                                    <input type="checkbox" name="is_default" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                    Make default
                                </label>
                            </form>

                            @if ($currentView)
                                <div class="grid grid-cols-2 gap-2 border-t border-slate-200 p-3">
                                    @if ($currentView->isManageableBy(Auth::user()))
                                        <form method="POST" action="{{ route('saved-views.update', $currentView) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="resource" value="{{ $resource }}">
                                            <input type="hidden" name="name" value="{{ $currentView->name }}">
                                            <input type="hidden" name="visibility" value="{{ $currentView->visibility }}">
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

                    <form method="GET" action="{{ route('people.index') }}" class="relative min-w-64 flex-1 lg:max-w-md">
                        @foreach ($filters as $key => $value)
                            @if ($key !== 'search' && $value !== '')
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        @foreach ($selectedColumns as $column)
                            <input type="hidden" name="columns[]" value="{{ $column }}">
                        @endforeach
                        <input type="hidden" name="sort" value="{{ $sort['column'] }}">
                        <input type="hidden" name="direction" value="{{ $sort['direction'] }}">
                        <input type="hidden" name="per_page" value="{{ $perPage }}">
                        <input x-ref="quickSearch" name="search" value="{{ $filters['search'] }}" class="crm-input-dense pl-9" placeholder="Search people...">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">/</span>
                    </form>

                    <button type="button" class="crm-toolbar-button" :class="filtersOpen ? 'crm-toolbar-button-active' : ''" @click="filtersOpen = true">Filters <span class="text-xs text-slate-400">F</span></button>
                    <button type="button" class="crm-toolbar-button" :class="columnsOpen ? 'crm-toolbar-button-active' : ''" @click="columnsOpen = !columnsOpen">Columns <span class="text-xs text-slate-400">C</span></button>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-sm text-slate-500">
                    <span x-text="resultCountText()">{{ $people->total() === 0 ? '0 of 0 people' : number_format($people->firstItem()).'-'.number_format($people->lastItem()).' of '.number_format($people->total()).' people' }}</span>
                    <div class="relative" @click.outside="settingsOpen = false">
                        <button type="button" class="crm-toolbar-button px-2" :class="settingsOpen ? 'crm-toolbar-button-active' : ''" @click="settingsOpen = !settingsOpen; viewsOpen = false; columnsOpen = false" aria-label="Table settings" :aria-expanded="settingsOpen.toString()">
                            <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" aria-hidden="true">
                                <path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.38a2 2 0 0 0-.73-2.73l-.15-.09a2 2 0 0 1-1-1.74v-.51a2 2 0 0 1 1-1.72l.15-.1a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                        </button>

                        <div x-show="settingsOpen" x-transition class="crm-popover right-0 w-64 p-3 text-left" style="display: none;">
                            <div class="space-y-3">
                                <div>
                                    <p class="mb-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Density</p>
                                    <div class="grid grid-cols-2 gap-2">
                                        <button type="button" class="crm-toolbar-button justify-center" :class="density === 'compact' ? 'crm-toolbar-button-active' : ''" @click="setDensity('compact')">Compact</button>
                                        <button type="button" class="crm-toolbar-button justify-center" :class="density === 'comfortable' ? 'crm-toolbar-button-active' : ''" @click="setDensity('comfortable')">Comfortable</button>
                                    </div>
                                </div>

                                <form method="GET" action="{{ route('people.index') }}" class="space-y-2">
                                    @foreach ($filters as $key => $value)
                                        @if ($value !== '')
                                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                        @endif
                                    @endforeach
                                    @foreach ($selectedColumns as $column)
                                        <input type="hidden" name="columns[]" value="{{ $column }}">
                                    @endforeach
                                    <input type="hidden" name="sort" value="{{ $sort['column'] }}">
                                    <input type="hidden" name="direction" value="{{ $sort['direction'] }}">
                                    <label class="block text-xs font-semibold uppercase tracking-[0.14em] text-slate-500" for="people-per-page">Rows per page</label>
                                    <select id="people-per-page" name="per_page" class="crm-select-dense" @change="setPerPage($event)">
                                        @foreach ($perPageOptions as $option)
                                            <option value="{{ $option }}" @selected($perPage === $option)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @if ($activeFilters->isNotEmpty())
                <div class="flex gap-2 overflow-x-auto border-b border-slate-200 bg-slate-50 px-3 py-2">
                    @foreach ($activeFilters as $filter)
                        <span class="crm-chip shrink-0">{{ $filter }}</span>
                    @endforeach
                    <a href="{{ route('people.index', ['per_page' => $perPage, 'columns' => $selectedColumns, 'sort' => $sort['column'], 'direction' => $sort['direction']]) }}" class="crm-chip shrink-0 hover:bg-white">Clear</a>
                </div>
            @endif

            <div class="crm-table-region relative">
                <div x-show="selectionCount() > 0" x-transition.opacity.scale class="absolute inset-x-3 bottom-5 z-30 flex items-center justify-between gap-3 rounded-2xl border border-cyan-300/40 bg-slate-950 px-3 py-2 text-sm text-white shadow-2xl shadow-slate-950/30 ring-1 ring-cyan-300/30 sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 sm:rounded-full" style="display: none;">
                    <span class="inline-flex items-center gap-2 whitespace-nowrap font-semibold"><span class="rounded-full bg-cyan-400 px-2 py-0.5 text-xs text-slate-950" x-text="selectionCountText()"></span> selected</span>
                    <div class="flex items-center gap-3 whitespace-nowrap" aria-live="polite">
                        <button type="button" class="font-semibold text-cyan-100 hover:text-white" @click="copySelectedEmails()" x-text="bulkCopyMessage || 'Copy emails'"></button>
                        <button type="button" class="font-semibold text-slate-300 hover:text-white" @click="clearSelection()">Clear</button>
                    </div>
                </div>

                <div x-show="columnsOpen" x-transition @click.outside="columnsOpen = false" class="crm-popover right-3 top-2 w-72" style="display: none;">
                    <form method="GET" action="{{ route('people.index') }}" class="p-3">
                        @foreach ($filters as $key => $value)
                            @if ($value !== '')
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <input type="hidden" name="sort" value="{{ $sort['column'] }}">
                        <input type="hidden" name="direction" value="{{ $sort['direction'] }}">
                        <input type="hidden" name="per_page" value="{{ $perPage }}">
                        <div class="mb-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Visible columns</div>
                        <div class="max-h-80 space-y-1 overflow-y-auto">
                            @foreach ($availableColumns as $key => $label)
                                <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                    <input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, $selectedColumns, true)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        <button class="mt-3 w-full justify-center crm-button-primary" type="submit">Apply columns</button>
                    </form>
                </div>

                <div x-ref="scrollContainer" class="crm-table-wrap" :class="selectionCount() > 0 ? 'pb-16' : ''">
                    <table class="crm-data-table w-full">
                        <thead>
                            <tr>
                                <th class="w-10"><input type="checkbox" @change="toggleVisibleRows($event)" class="bulk-select-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></th>
                                @foreach ($selectedColumns as $key)
                                    @php
                                        $label = $availableColumns[$key];
                                        $isSorted = $sort['column'] === $key;
                                        $nextDirection = $isSorted && $sort['direction'] === 'asc' ? 'desc' : 'asc';
                                        $sortUrl = route('people.index', array_merge(request()->except('page'), ['sort' => $key, 'direction' => $nextDirection]));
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
                            </tr>
                        </thead>
                        <tbody id="people-rows">
                            @forelse ($people as $person)
                                @php
                                    $profileSummaries = $person->profileSummaries();
                                    $primaryProfileSummary = $profileSummaries[0] ?? null;
                                    $primaryProfileLabel = $primaryProfileSummary
                                        ? trim($primaryProfileSummary['label'].(! empty($primaryProfileSummary['detail']) ? ': '.$primaryProfileSummary['detail'] : ''))
                                        : 'Person';
                                @endphp
                                <tr class="hover:bg-sky-50/40" data-row-id="{{ $person->id }}" data-email="{{ $person->email }}" data-name="{{ $person->full_name }}" data-primary="{{ $primaryProfileLabel }}" data-secondary="{{ $person->homeChurch?->display_name }}" data-phone="{{ $person->formatted_phone }}" data-url="{{ route('people.show', $person) }}">
                                    <td><input type="checkbox" value="{{ $person->id }}" :checked="isRowSelected('{{ $person->id }}')" @change="toggleRow('{{ $person->id }}', $event.target.checked)" class="row-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></td>
                                    @foreach ($selectedColumns as $key)
                                        @switch($key)
                                            @case('name')
                                                <td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', $person) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="hover:text-sky-700">{{ $person->full_name }}</a></td>
                                                @break
                                            @case('profiles')
                                                <td class="min-w-64">
                                                    <div class="flex flex-wrap gap-1.5">
                                                        @forelse ($profileSummaries as $summary)
                                                            <span @class([
                                                                'inline-flex max-w-full items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1',
                                                                'bg-cyan-50 text-cyan-800 ring-cyan-200' => $summary['tone'] === 'recruiting',
                                                                'bg-emerald-50 text-emerald-800 ring-emerald-200' => $summary['tone'] === 'ministry',
                                                                'bg-violet-50 text-violet-800 ring-violet-200' => $summary['tone'] === 'academic',
                                                                'bg-amber-50 text-amber-800 ring-amber-200' => $summary['tone'] === 'speaker',
                                                                'bg-slate-100 text-slate-700 ring-slate-200' => ! in_array($summary['tone'], ['recruiting', 'ministry', 'academic', 'speaker'], true),
                                                            ]) title="{{ $summary['detail'] ? $summary['label'].': '.$summary['detail'] : $summary['label'] }}">
                                                                <span>{{ $summary['label'] }}</span>
                                                                @if ($summary['detail'])
                                                                    <span class="font-medium opacity-80">{{ $summary['detail'] }}</span>
                                                                @endif
                                                            </span>
                                                        @empty
                                                            <span class="text-sm text-slate-400">Contact</span>
                                                        @endforelse
                                                    </div>
                                                </td>
                                                @break
                                            @case('tags')
                                                <td>
                                                    <div class="flex gap-1">
                                                        @forelse ($person->tags->take(3) as $tag)
                                                            <span class="rounded bg-sky-100 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700">{{ $tag->name }}</span>
                                                        @empty
                                                            @foreach (collect($person->roles)->take(2) as $role)
                                                                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold text-slate-700">{{ $role }}</span>
                                                            @endforeach
                                                        @endforelse
                                                    </div>
                                                </td>
                                                @break
                                            @case('ministry_role')
                                                <td>{{ $person->ministry_role_label ?: 'N/A' }}</td>
                                                @break
                                            @case('home_church')
                                                <td title="{{ $person->homeChurch?->display_name }}">
                                                    @if ($person->homeChurch)
                                                        <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="font-medium text-slate-700 hover:text-sky-700">{{ str($person->homeChurch->shortened_name)->limit(36) }}</a>
                                                    @else
                                                        Unassigned
                                                    @endif
                                                </td>
                                                @break
                                            @case('email')
                                                <td>{{ $person->email ?: 'No email' }}</td>
                                                @break
                                            @case('phone')
                                                <td>{{ $person->formatted_phone ?: 'No phone' }}</td>
                                                @break
                                            @case('hs_grad_year')
                                                <td>{{ $person->effectiveHsGradYear() ?: 'N/A' }}</td>
                                                @break
                                            @case('pbc_grad_year')
                                                <td>{{ $person->effectivePbcGradYear() ?: 'N/A' }}</td>
                                                @break
                                            @case('origin')
                                                <td>{{ $person->effectiveOrigin() ? str($person->effectiveOrigin())->replace('_', ' ')->title() : 'N/A' }}</td>
                                                @break
                                            @case('updated_at')
                                                <td>{{ $person->updated_at?->format('M j, Y') }}</td>
                                                @break
                                        @endswitch
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="{{ $visibleColumnCount }}" class="px-4 py-8 text-center text-sm text-slate-500">No people match the current filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                    <div id="people-rows-pagination" data-next-url="{{ $people->nextPageUrl() }}"></div>
                    <div x-ref="sentinel" class="h-8"></div>
                    <div x-show="loading" class="border-t border-slate-200 bg-slate-50 px-4 py-3 text-center text-sm font-medium text-slate-600" style="display: none;">Loading more people...</div>
                    <div x-show="error" class="border-t border-red-200 bg-red-50 px-4 py-3 text-center text-sm font-medium text-red-700" style="display: none;">Could not load more people. <button type="button" @click="loadMore()" class="font-semibold underline">Retry</button></div>
                </div>
            </div>

            <div x-show="filtersOpen" x-transition.opacity class="fixed inset-0 z-40 bg-slate-950/30" style="display: none;" @click="filtersOpen = false"></div>
            <aside x-show="filtersOpen" x-transition class="crm-drawer" style="display: none;">
                <form method="GET" action="{{ route('people.index') }}" class="flex min-h-full flex-col">
                    @foreach ($selectedColumns as $column)
                        <input type="hidden" name="columns[]" value="{{ $column }}">
                    @endforeach
                    <input type="hidden" name="sort" value="{{ $sort['column'] }}">
                    <input type="hidden" name="direction" value="{{ $sort['direction'] }}">
                    <input type="hidden" name="per_page" value="{{ $perPage }}">
                    <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Filters</p>
                            <h3 class="text-lg font-semibold text-slate-950">People directory</h3>
                        </div>
                        <button type="button" class="crm-toolbar-button" @click="filtersOpen = false">Esc</button>
                    </div>

                    <div class="grid flex-1 gap-4 overflow-y-auto p-4 sm:grid-cols-2">
                        <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, email, or phone"></div>
                        <div><x-input-label for="relationship_status" :value="'Profile status'" /><select id="relationship_status" name="relationship_status" class="crm-select-dense mt-1"><option value="">All statuses</option>@foreach ($relationshipStatuses as $status)<option value="{{ $status }}" @selected($filters['relationship_status'] === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
                        <div><x-input-label for="interest_level" :value="'Interest Level'" /><select id="interest_level" name="interest_level" class="crm-select-dense mt-1"><option value="">All interest levels</option>@foreach ($interestLevels as $level)<option value="{{ $level }}" @selected($filters['interest_level'] === $level)>{{ $level }}</option>@endforeach</select></div>
                        <div><x-input-label for="ministry_role" :value="'Ministry role'" /><select id="ministry_role" name="ministry_role" class="crm-select-dense mt-1"><option value="">All ministry roles</option>@foreach ($ministryRoleOptions as $value => $label)<option value="{{ $value }}" @selected($filters['ministry_role'] === $value)>{{ $label }}</option>@endforeach</select></div>
                        <div>
                            <x-church-search-select name="home_church_id" label="Home Church" :selected="$filters['home_church_id']" empty-option="All home churches" dense />
                        </div>
                        <div>
                            <x-church-search-select name="recruited_church_id" label="Recruited Church" :selected="$filters['recruited_church_id']" empty-option="All recruited churches" dense />
                        </div>
                        <div><x-input-label for="hs_grad_year" :value="'HS grad year'" /><select id="hs_grad_year" name="hs_grad_year" class="crm-select-dense mt-1"><option value="">All years</option>@foreach ($hsGradYears as $year)<option value="{{ $year }}" @selected($filters['hs_grad_year'] === (string) $year)>{{ $year }}</option>@endforeach</select></div>
                        <div><x-input-label for="pbc_grad_year" :value="'PBC grad year'" /><select id="pbc_grad_year" name="pbc_grad_year" class="crm-select-dense mt-1"><option value="">All years</option>@foreach ($pbcGradYears as $year)<option value="{{ $year }}" @selected($filters['pbc_grad_year'] === (string) $year)>{{ $year }}</option>@endforeach</select></div>
                        <div><x-input-label for="origin" :value="'Origin'" /><select id="origin" name="origin" class="crm-select-dense mt-1"><option value="">All origins</option>@foreach ($origins as $origin)<option value="{{ $origin }}" @selected($filters['origin'] === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
                        <div><x-input-label for="has_email" :value="'Email'" /><select id="has_email" name="has_email" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_email'] === 'yes')>Has email</option><option value="no" @selected($filters['has_email'] === 'no')>Missing email</option></select></div>
                        <div><x-input-label for="has_phone" :value="'Phone'" /><select id="has_phone" name="has_phone" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_phone'] === 'yes')>Has phone</option><option value="no" @selected($filters['has_phone'] === 'no')>Missing phone</option></select></div>
                    </div>

                    <div class="flex items-center justify-between border-t border-slate-200 p-4">
                        <a href="{{ route('people.index', ['per_page' => $perPage, 'columns' => $selectedColumns]) }}" class="text-sm font-semibold text-slate-600">Clear filters</a>
                        <button class="crm-button-primary" type="submit">Apply filters</button>
                    </div>
                </form>
            </aside>

        </section>
    </div>
</x-app-layout>
