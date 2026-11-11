@props([
    'rowsId',
    'resource',
    'routeName',
    'paginator',
    'resultLabel',
    'allLabel',
    'searchPlaceholder',
    'filters',
    'activeFilters',
    'availableColumns',
    'selectedColumns',
    'exportColumns' => [],
    'sortableColumns',
    'sort',
    'perPage',
    'perPageOptions',
    'perPageCookieName',
    'preferenceCookieScope',
    'density',
    'densityCookieName',
    'savedViews',
    'currentView',
    'systemViews',
    'createUrl' => '',
    'createDrawerUrl' => '',
    'createDrawerKey' => '',
    'bulkEmailUrl' => '',
    'bulkExportUrl' => '',
    'bulkApplyTagUrl' => '',
    'bulkTagOptions' => collect(),
    'bulkCampaignUrl' => '',
    'bulkBroadcastUrl' => '',
    'campaignEnrollmentCampaigns' => collect(),
    'campaignEnrollmentCallers' => collect(),
    'selectable' => false,
    'filterTitle' => 'Filters',
    'filterHeading' => null,
    'clearFiltersParams' => [],
    'printTitle' => null,
    'printDescription' => null,
    'printFilters' => null,
    'printLandscapeColumnThreshold' => 5,
])

@php
    $canExport = auth()->user()?->can(App\Support\PermissionCatalog::DATA_EXPORT);
    $bulkEmailUrl = $canExport ? $bulkEmailUrl : '';
    $bulkExportUrl = $canExport ? $bulkExportUrl : '';
    $bulkBroadcastUrl = auth()->user()?->can(App\Support\PermissionCatalog::BROADCASTS_SEND) ? $bulkBroadcastUrl : '';
    $filterHeading ??= $allLabel;
    $printTitle ??= $allLabel;
    $printFilters = collect($printFilters ?? $activeFilters);
    $visibleColumnCount = count($selectedColumns) + ($selectable ? 1 : 0);
    $clearParams = array_merge([
        'per_page' => $perPage,
        'columns' => $selectedColumns,
        'sort' => $sort['column'],
        'direction' => $sort['direction'],
    ], $clearFiltersParams);
    $xData = [
        'rowsId' => $rowsId,
        'initialNextUrl' => $paginator->nextPageUrl(),
        'resource' => $resource,
        'createUrl' => $createUrl,
        'createDrawerUrl' => $createDrawerUrl,
        'createDrawerKey' => $createDrawerKey,
        'initialDensity' => $density,
        'densityCookieName' => $densityCookieName,
        'perPageCookieName' => $perPageCookieName,
        'preferenceCookieScope' => $preferenceCookieScope,
        'initialTotal' => $paginator->total(),
        'initialFrom' => $paginator->firstItem() ?? 0,
        'initialTo' => $paginator->lastItem() ?? 0,
        'resultLabel' => $resultLabel,
        'visibleColumns' => $selectedColumns,
        'exportColumns' => $exportColumns,
        'bulkEmailUrl' => $bulkEmailUrl,
        'bulkExportUrl' => $bulkExportUrl,
        'bulkApplyTagUrl' => $bulkApplyTagUrl,
        'bulkCampaignUrl' => $bulkCampaignUrl,
        'bulkBroadcastUrl' => $bulkBroadcastUrl,
        'bulkFilters' => $filters,
        'bulkFilterLabels' => $printFilters->values()->all(),
    ];
@endphp

@if (count($selectedColumns) > $printLandscapeColumnThreshold)
    <style data-crm-print-orientation="landscape">
        @page { size: Letter landscape; }
    </style>
@endif

<section
    x-data='powerTable(@json($xData))'
    @if ($selectable) x-effect="syncBulkCheckbox(selectionCount())" @endif
    @keydown.window="handleShortcut($event)"
    data-density="{{ $density }}"
    :data-density="density"
    data-selectable="{{ $selectable ? 'true' : 'false' }}"
    class="crm-panel-dense crm-table-panel"
>
    <div class="crm-print-header">
        <h1>{{ $printTitle }}</h1>
        @if ($printDescription)
            <p class="crm-print-description">{{ $printDescription }}</p>
        @endif
        @if ($printFilters->isNotEmpty())
            <p class="crm-print-filters"><strong>Filters:</strong> {{ $printFilters->join(' | ') }}</p>
        @endif
        <p class="crm-print-meta">
            <span x-text="printCountText()">{{ number_format($paginator->count()) }} shown of {{ number_format($paginator->total()) }} matching {{ $resultLabel }}</span>
            <span>Printed {{ now()->format('Y-m-d g:i A') }}</span>
        </p>
    </div>

    <div class="crm-toolbar crm-print-exclude">
        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
            <div class="relative" @click.outside="viewsOpen = false">
                <button type="button" class="crm-toolbar-button min-w-52 justify-between" @click="viewsOpen = !viewsOpen">
                    <span class="truncate">{{ $currentView?->name ?? $allLabel }}</span>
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
                            @foreach ((array) $value as $item)
                                @if ($item !== '')
                                    <input type="hidden" name="filters[{{ $key }}]{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">
                                @endif
                            @endforeach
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
                                @can(App\Support\PermissionCatalog::SHARED_VIEWS_PUBLISH)<option value="public">Shared</option>@endcan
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
                                    @foreach ($filters as $key => $value)
                                        @foreach ((array) $value as $item)
                                            @if ($item !== '')
                                                <input type="hidden" name="filters[{{ $key }}]{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">
                                            @endif
                                        @endforeach
                                    @endforeach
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

            <form method="GET" action="{{ route($routeName) }}" class="relative min-w-64 flex-1 lg:max-w-md">
                @foreach ($filters as $key => $value)
                    @if ($key !== 'search')
                        @foreach ((array) $value as $item)
                            @if ($item !== '')
                                <input type="hidden" name="{{ $key }}{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">
                            @endif
                        @endforeach
                    @endif
                @endforeach
                @foreach ($selectedColumns as $column)
                    <input type="hidden" name="columns[]" value="{{ $column }}">
                @endforeach
                <input type="hidden" name="sort" value="{{ $sort['column'] }}">
                <input type="hidden" name="direction" value="{{ $sort['direction'] }}">
                <input type="hidden" name="per_page" value="{{ $perPage }}">
                <input x-ref="quickSearch" name="search" value="{{ $filters['search'] }}" class="crm-input-dense pl-9" placeholder="{{ $searchPlaceholder }}">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">/</span>
            </form>

            @unless (isset($filtersBar))
                <button type="button" class="crm-toolbar-button" :class="filtersOpen ? 'crm-toolbar-button-active' : ''" @click="filtersOpen = true">Filters <span class="text-xs text-slate-400">F</span></button>
            @endunless
            <button type="button" class="crm-toolbar-button" :class="columnsOpen ? 'crm-toolbar-button-active' : ''" @click="columnsOpen = !columnsOpen">Columns <span class="text-xs text-slate-400">C</span></button>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-sm text-slate-500">
            <span x-text="resultCountText()">{{ $paginator->total() === 0 ? '0 of 0 '.$resultLabel : number_format($paginator->firstItem()).'-'.number_format($paginator->lastItem()).' of '.number_format($paginator->total()).' '.$resultLabel }}</span>
            <div class="relative" @click.outside="settingsOpen = false">
                <button type="button" class="crm-toolbar-button px-2" :class="settingsOpen ? 'crm-toolbar-button-active' : ''" @click="settingsOpen = !settingsOpen; viewsOpen = false; columnsOpen = false" aria-label="Table settings" :aria-expanded="settingsOpen.toString()">
                    <x-lucide-settings class="h-4 w-4" />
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

                        <form method="GET" action="{{ route($routeName) }}" class="space-y-2">
                            @foreach ($filters as $key => $value)
                                @foreach ((array) $value as $item)
                                    @if ($item !== '')
                                        <input type="hidden" name="{{ $key }}{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">
                                    @endif
                                @endforeach
                            @endforeach
                            @foreach ($selectedColumns as $column)
                                <input type="hidden" name="columns[]" value="{{ $column }}">
                            @endforeach
                            <input type="hidden" name="sort" value="{{ $sort['column'] }}">
                            <input type="hidden" name="direction" value="{{ $sort['direction'] }}">
                            <label class="block text-xs font-semibold uppercase tracking-[0.14em] text-slate-500" for="{{ $resource }}-per-page">Rows per page</label>
                            <select id="{{ $resource }}-per-page" name="per_page" class="crm-select-dense" @change="setPerPage($event)">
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

    @isset($filtersBar)
        <div class="crm-print-exclude border-b border-slate-200 bg-slate-50/80 px-3 py-3">
            {{ $filtersBar }}
        </div>
    @endisset

    @if ($activeFilters->isNotEmpty())
        <div class="crm-print-exclude flex gap-2 overflow-x-auto border-b border-slate-200 bg-slate-50 px-3 py-2">
            @foreach ($activeFilters as $filter)
                <span class="crm-chip shrink-0">{{ $filter }}</span>
            @endforeach
            <a href="{{ route($routeName, $clearParams) }}" class="crm-chip shrink-0 hover:bg-white">Clear</a>
        </div>
    @endif

    <div class="crm-table-region relative">
        @if ($selectable)
            <div class="crm-print-exclude">
                <x-export-columns-modal :export-columns="$exportColumns" />
            </div>

            @if ($bulkApplyTagUrl)
                <template x-teleport="body">
                <div x-show="selectionCount() > 0 && bulkTagOpen" x-transition.opacity class="crm-print-exclude fixed inset-0 z-50 flex items-center justify-center bg-slate-950/30 p-4" style="display: none;" @click.self="bulkTagOpen = false">
                    <div class="w-full max-w-sm rounded-2xl border border-sky-200 bg-white p-4 text-sm text-slate-700 shadow-2xl shadow-slate-950/20">
                        <form class="space-y-3" @submit.prevent="submitBulkApplyTag($refs.bulkApplyTagSelect.value)">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-sky-600">Apply Tag</p>
                                <p class="mt-1 text-xs text-slate-500"><span x-text="selectionCountText()"></span> selected people will receive the selected tag.</p>
                            </div>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Tag</span>
                                <select x-ref="bulkApplyTagSelect" class="crm-select-dense mt-1" required @disabled($bulkTagOptions->isEmpty())>
                                    <option value="" disabled selected>Choose tag</option>
                                    @foreach ($bulkTagOptions as $tag)
                                        <option value="{{ $tag->id }}">{{ $tag->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            @if ($bulkTagOptions->isEmpty())
                                <p class="text-xs text-slate-500">No active tags are available.</p>
                            @endif
                            <div class="flex items-center justify-between gap-2">
                                <button type="button" class="text-sm font-semibold text-slate-500 hover:text-slate-900" @click="bulkTagOpen = false">Cancel</button>
                                <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs" @disabled($bulkTagOptions->isEmpty())>Apply tag</button>
                            </div>
                        </form>
                    </div>
                </div>
                </template>
            @endif

            @if ($bulkCampaignUrl && $campaignEnrollmentCampaigns->isNotEmpty())
                <x-campaign-enrollment-modal :campaigns="$campaignEnrollmentCampaigns" :callers="$campaignEnrollmentCallers" />
            @endif

            <div x-show="selectionCount() > 0" x-transition.opacity.scale @click.outside="bulkActionsOpen = false" class="crm-print-exclude absolute inset-x-3 bottom-5 z-30 flex items-center justify-between gap-3 rounded-2xl border border-cyan-300/40 bg-slate-950 px-3 py-2 text-sm text-white shadow-2xl shadow-slate-950/30 ring-1 ring-cyan-300/30 sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 sm:rounded-full" style="display: none;">
                <span class="inline-flex items-center gap-2 whitespace-nowrap font-semibold"><span class="rounded-full bg-cyan-400 px-2 py-0.5 text-xs text-slate-950" x-text="selectionCountText()"></span> selected</span>
                <div class="relative flex items-center gap-3 whitespace-nowrap" aria-live="polite">
                    <button type="button" class="font-semibold text-cyan-100 hover:text-white" @click="bulkActionsOpen = !bulkActionsOpen">Actions</button>
                    <div x-show="bulkActionsOpen" x-transition class="absolute bottom-full right-0 mb-2 w-52 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 text-left text-sm text-slate-700 shadow-xl" style="display: none;">
                        @if ($bulkApplyTagUrl)
                            <button type="button" class="block w-full px-3 py-2 text-left font-semibold hover:bg-slate-50" @click="bulkTagOpen = true; bulkActionsOpen = false">Apply tag</button>
                        @endif
                        @if ($bulkCampaignUrl && $campaignEnrollmentCampaigns->isNotEmpty())
                            <button type="button" class="block w-full px-3 py-2 text-left font-semibold hover:bg-slate-50" @click="bulkCampaignOpen = true; bulkActionsOpen = false">Add to campaign</button>
                        @endif
                        @if ($bulkBroadcastUrl)
                            <button type="button" class="block w-full px-3 py-2 text-left font-semibold hover:bg-slate-50" @click="submitBulkBroadcast()">Send email</button>
                        @endif
                        @if ($canExport)
                            <button type="button" class="block w-full px-3 py-2 text-left font-semibold hover:bg-slate-50" @click="copySelectedEmails()" x-text="bulkCopyMessage || 'Copy emails'"></button>
                            <button type="button" class="block w-full px-3 py-2 text-left font-semibold hover:bg-slate-50" @click="exportSelectedCsv()">Export CSV</button>
                        @endif
                    </div>
                    <button type="button" class="font-semibold text-slate-300 hover:text-white" @click="clearSelection()">Clear</button>
                </div>
            </div>
        @endif

        <div x-show="columnsOpen" x-transition @click.outside="columnsOpen = false" class="crm-print-exclude crm-popover right-3 top-2 w-72" style="display: none;">
            <form method="GET" action="{{ route($routeName) }}" class="p-3">
                @foreach ($filters as $key => $value)
                    @foreach ((array) $value as $item)
                        @if ($item !== '')
                            <input type="hidden" name="{{ $key }}{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">
                        @endif
                    @endforeach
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
                        @if ($selectable)
                            <th class="crm-print-selection w-10"><input type="checkbox" @change="toggleVisibleRows($event)" class="bulk-select-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></th>
                        @endif
                        @foreach ($selectedColumns as $key)
                            @php
                                $label = $availableColumns[$key];
                                $isSorted = $sort['column'] === $key;
                                $nextDirection = $isSorted && $sort['direction'] === 'asc' ? 'desc' : 'asc';
                                $sortUrl = route($routeName, array_merge(request()->except('page'), ['sort' => $key, 'direction' => $nextDirection]));
                            @endphp
                            <th @class(['crm-sticky-col' => $key === 'name'])>
                                @if (array_key_exists($key, $sortableColumns))
                                    <a href="{{ $sortUrl }}" class="crm-sort-header-link hover:text-slate-900">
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
                <tbody id="{{ $rowsId }}">
                    {{ $slot }}
                    @isset($empty)
                        @if ($paginator->isEmpty())
                            <tr><td colspan="{{ $visibleColumnCount }}" class="px-4 py-8 text-center text-sm text-slate-500">{{ $empty }}</td></tr>
                        @endif
                    @endisset
                </tbody>
            </table>

            <div id="{{ $rowsId }}-pagination" data-next-url="{{ $paginator->nextPageUrl() }}"></div>
            <div x-ref="sentinel" class="crm-print-exclude h-8"></div>
            <div x-show="loading" class="crm-print-exclude border-t border-slate-200 bg-slate-50 px-4 py-3 text-center text-sm font-medium text-slate-600" style="display: none;">Loading more {{ $resultLabel }}...</div>
            <div x-show="error" class="crm-print-exclude border-t border-red-200 bg-red-50 px-4 py-3 text-center text-sm font-medium text-red-700" style="display: none;">Could not load more {{ $resultLabel }}. <button type="button" @click="loadMore()" class="font-semibold underline">Retry</button></div>
        </div>
    </div>

    <template x-teleport="body">
    <div>
    <div x-show="filtersOpen" x-transition.opacity class="crm-print-exclude fixed inset-0 z-40 bg-slate-950/30" style="display: none;" @click="filtersOpen = false"></div>
    <aside x-show="filtersOpen" x-transition class="crm-print-exclude crm-drawer" style="display: none;">
        <form method="GET" action="{{ route($routeName) }}" class="flex min-h-full flex-col">
            @foreach ($selectedColumns as $column)
                <input type="hidden" name="columns[]" value="{{ $column }}">
            @endforeach
            <input type="hidden" name="sort" value="{{ $sort['column'] }}">
            <input type="hidden" name="direction" value="{{ $sort['direction'] }}">
            <input type="hidden" name="per_page" value="{{ $perPage }}">
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">{{ $filterTitle }}</p>
                    <h3 class="text-lg font-semibold text-slate-950">{{ $filterHeading }}</h3>
                </div>
                <button type="button" class="crm-drawer-icon-button" @click="filtersOpen = false" aria-label="Close filters" title="Close (Esc)">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <div class="grid flex-1 gap-4 overflow-y-auto p-4 sm:grid-cols-2">
                {{ $filtersDrawer ?? '' }}
            </div>

            <div class="flex items-center justify-between border-t border-slate-200 p-4">
                <a href="{{ route($routeName, ['per_page' => $perPage, 'columns' => $selectedColumns]) }}" class="text-sm font-semibold text-slate-600">Clear filters</a>
                <button class="crm-button-primary" type="submit">Apply filters</button>
            </div>
        </form>
    </aside>
    </div>
    </template>
</section>
