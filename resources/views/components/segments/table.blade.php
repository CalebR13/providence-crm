@props([
    'rowsId',
    'records',
    'routeName',
    'resource',
    'resultLabel',
    'searchPlaceholder',
    'emptyMessage',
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
    'bulkEmailUrl',
    'bulkExportUrl',
    'bulkApplyTagUrl' => null,
    'bulkTagOptions' => collect(),
    'bulkCampaignUrl' => null,
    'campaignEnrollmentCampaigns' => collect(),
    'campaignEnrollmentCallers' => collect(),
    'bulkRecruiterUrl' => null,
    'bulkStageUrl' => null,
    'bulkStageOptions' => [],
    'bulkDeactivateUrl' => null,
    'bulkRemoveUrl' => null,
    'bulkBroadcastUrl' => null,
    'bulkInactiveReasons' => [],
    'bulkRecruiterOptions' => collect(),
    'bulkAssigneeLabel' => 'Recruiter',
    'bulkRecordLabel' => 'recruits',
    'filterDrawerUrl',
    'loadingLabel',
    'createUrl' => null,
    'createDrawerUrl' => null,
    'createDrawerKey' => null,
    'clearFiltersParams' => [],
    'visibleColumnCount' => count($selectedColumns) + 1,
    'printTitle' => null,
    'printDescription' => null,
    'printFilters' => null,
    'printLandscapeColumnThreshold' => 5,
    'refreshUrl' => null,
])

@php
    $createUrl ??= route('people.create');
    $createDrawerUrl ??= route('people.drawer.create');
    $createDrawerKey ??= 'people.create';
    $segmentScope = App\Models\SegmentScope::resourceKeyToScope($resource);
    $canEditSegment = $segmentScope && auth()->user()?->canEditSegment($segmentScope);
    $canExport = auth()->user()?->can(App\Support\PermissionCatalog::DATA_EXPORT);
    $createUrl = $canEditSegment ? $createUrl : null;
    $createDrawerUrl = $canEditSegment ? $createDrawerUrl : null;
    $bulkApplyTagUrl = $canEditSegment ? $bulkApplyTagUrl : null;
    $bulkCampaignUrl = $canEditSegment ? $bulkCampaignUrl : null;
    $bulkRecruiterUrl = $canEditSegment ? $bulkRecruiterUrl : null;
    $bulkStageUrl = $canEditSegment ? $bulkStageUrl : null;
    $bulkDeactivateUrl = $canEditSegment ? $bulkDeactivateUrl : null;
    $bulkRemoveUrl = $canEditSegment ? $bulkRemoveUrl : null;
    $bulkEmailUrl = $canExport ? $bulkEmailUrl : null;
    $bulkExportUrl = $canExport ? $bulkExportUrl : null;
    $bulkBroadcastUrl = auth()->user()?->can(App\Support\PermissionCatalog::BROADCASTS_SEND) ? $bulkBroadcastUrl : null;
    $clearParams = array_merge([
        'per_page' => $perPage,
        'columns' => $selectedColumns,
        'sort' => $sort['column'],
        'direction' => $sort['direction'],
    ], $clearFiltersParams);
    $printTitle ??= $systemViews[0]['name'] ?? 'Records';
    $printFilters = collect($printFilters ?? $activeFilters);
@endphp

@if (count($selectedColumns) > $printLandscapeColumnThreshold)
    <style data-crm-print-orientation="landscape">
        @page { size: Letter landscape; }
    </style>
@endif

<section
    x-data='powerTable({ rowsId: @json($rowsId), initialNextUrl: @json($records->nextPageUrl()), resource: @json($resource), createUrl: @json($createUrl), createDrawerUrl: @json($createDrawerUrl), createDrawerKey: @json($createDrawerKey), initialDensity: @json($density), densityCookieName: @json($densityCookieName), perPageCookieName: @json($perPageCookieName), preferenceCookieScope: @json($preferenceCookieScope), filterDrawerUrl: @json($filterDrawerUrl), initialTotal: @json($records->total()), initialFrom: @json($records->firstItem() ?? 0), initialTo: @json($records->lastItem() ?? 0), resultLabel: @json($resultLabel), visibleColumns: @json($selectedColumns), exportColumns: @json($exportColumns), bulkEmailUrl: @json($bulkEmailUrl), bulkExportUrl: @json($bulkExportUrl), bulkApplyTagUrl: @json($bulkApplyTagUrl), bulkCampaignUrl: @json($bulkCampaignUrl), bulkRecruiterUrl: @json($bulkRecruiterUrl), bulkStageUrl: @json($bulkStageUrl), bulkDeactivateUrl: @json($bulkDeactivateUrl), bulkRemoveUrl: @json($bulkRemoveUrl), bulkBroadcastUrl: @json($bulkBroadcastUrl), bulkFilters: @json($filters), bulkFilterLabels: @json($printFilters->values()), bulkRecordLabel: @json($bulkRecordLabel), refreshUrl: @json($refreshUrl) })'
    x-effect="syncBulkCheckbox(selectionCount())"
    @keydown.window="handleShortcut($event)"
    @campaign-members-changed.window="refreshAfterMutation($event.detail)"
    data-density="{{ $density }}"
    :data-density="density"
    data-selectable="true"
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
            <span x-text="printCountText()">{{ number_format($records->count()) }} shown of {{ number_format($records->total()) }} matching {{ $resultLabel }}</span>
            <span>Printed {{ now()->format('Y-m-d g:i A') }}</span>
        </p>
    </div>

    <div class="crm-toolbar crm-print-exclude">
        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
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
                @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                <input x-ref="quickSearch" name="search" value="{{ $filters['search'] }}" class="crm-input-dense pl-9" placeholder="{{ $searchPlaceholder }}"><span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">/</span>
            </form>

            <div class="relative" @click.outside="viewsOpen = false">
                <button type="button" class="crm-toolbar-button min-w-52 justify-between" @click="viewsOpen = !viewsOpen"><span class="truncate">{{ $currentView?->name ?? ($systemViews[0]['name'] ?? 'All records') }}</span><span class="text-slate-400">v</span></button>
                <div x-show="viewsOpen" x-transition class="crm-popover w-80" style="display: none;">
                    <div class="border-b border-slate-200 px-3 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">System views</div>
                    <div class="py-1">@foreach ($systemViews as $view)<a href="{{ $view['url'] }}" class="block px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ $view['name'] }}</a>@endforeach</div>
                    <div class="border-y border-slate-200 px-3 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">My views</div>
                    <div class="max-h-56 overflow-y-auto py-1">@forelse ($savedViews->where('user_id', Auth::id()) as $view)<a href="{{ route('saved-views.apply', $view) }}" class="flex items-center justify-between gap-3 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"><span class="truncate">{{ $view->name }}</span>@if ($view->is_default)<span class="text-[10px] font-bold uppercase text-sky-700">Default</span>@endif</a>@empty<p class="px-3 py-2 text-sm text-slate-500">No private views yet.</p>@endforelse</div>
                    <div class="border-y border-slate-200 px-3 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Shared views</div>
                    <div class="max-h-40 overflow-y-auto py-1">@forelse ($savedViews->where('visibility', 'public') as $view)<a href="{{ route('saved-views.apply', $view) }}" class="block px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ $view->name }}</a>@empty<p class="px-3 py-2 text-sm text-slate-500">No shared views yet.</p>@endforelse</div>
                    <form method="POST" action="{{ route('saved-views.store') }}" class="space-y-2 border-t border-slate-200 p-3">
                        @csrf
                        <input type="hidden" name="resource" value="{{ $resource }}">
                        @foreach ($filters as $key => $value)@foreach ((array) $value as $item)@if ($item !== '')<input type="hidden" name="filters[{{ $key }}]{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">@endif @endforeach @endforeach
                        @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                        <input type="hidden" name="sort[column]" value="{{ $sort['column'] }}"><input type="hidden" name="sort[direction]" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                        <input name="name" class="crm-input-dense" placeholder="Save current view as...">
                        <div class="flex items-center gap-2"><select name="visibility" class="crm-select-dense"><option value="private">Private</option>@can(App\Support\PermissionCatalog::SHARED_VIEWS_PUBLISH)<option value="public">Shared</option>@endcan</select><button class="crm-button-primary shrink-0" type="submit">Save</button></div>
                        <label class="flex items-center gap-2 text-xs font-medium text-slate-600"><input type="checkbox" name="is_default" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">Make default</label>
                    </form>

                    @if ($currentView)
                        <div class="grid grid-cols-2 gap-2 border-t border-slate-200 p-3">
                            @if ($currentView->isManageableBy(Auth::user()))
                                <form method="POST" action="{{ route('saved-views.update', $currentView) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="resource" value="{{ $resource }}"><input type="hidden" name="name" value="{{ $currentView->name }}"><input type="hidden" name="visibility" value="{{ $currentView->visibility }}">
                                    @foreach ($filters as $key => $value)@foreach ((array) $value as $item)@if ($item !== '')<input type="hidden" name="filters[{{ $key }}]{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">@endif @endforeach @endforeach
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

            @unless (isset($filtersBar))
                <button type="button" class="crm-toolbar-button" :class="filtersOpen ? 'crm-toolbar-button-active' : ''" @click="openFilters()">Filters <span class="text-xs text-slate-400">F</span></button>
            @endunless
            <button type="button" class="crm-toolbar-button" :class="columnsOpen ? 'crm-toolbar-button-active' : ''" @click="columnsOpen = !columnsOpen">Columns <span class="text-xs text-slate-400">C</span></button>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-sm text-slate-500">
            <span x-text="resultCountText()">{{ $records->total() === 0 ? '0 of 0 '.$resultLabel : number_format($records->firstItem()).'-'.number_format($records->lastItem()).' of '.number_format($records->total()).' '.$resultLabel }}</span>
            <div class="relative" @click.outside="settingsOpen = false">
                <button type="button" class="crm-toolbar-button px-2" :class="settingsOpen ? 'crm-toolbar-button-active' : ''" @click="settingsOpen = !settingsOpen; viewsOpen = false; columnsOpen = false" aria-label="Table settings" :aria-expanded="settingsOpen.toString()">
                    <x-lucide-settings class="h-4 w-4" />
                </button>

                <div x-show="settingsOpen" x-transition class="crm-popover right-0 w-64 p-3 text-left" style="display: none;">
                    <div class="space-y-3">
                        <div>
                            <p class="mb-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Density</p>
                            <div class="grid grid-cols-2 gap-2"><button type="button" class="crm-toolbar-button justify-center" :class="density === 'compact' ? 'crm-toolbar-button-active' : ''" @click="setDensity('compact')">Compact</button><button type="button" class="crm-toolbar-button justify-center" :class="density === 'comfortable' ? 'crm-toolbar-button-active' : ''" @click="setDensity('comfortable')">Comfortable</button></div>
                        </div>

                        <form method="GET" action="{{ route($routeName) }}" class="space-y-2">
                            @foreach ($filters as $key => $value)
                                @foreach ((array) $value as $item)@if ($item !== '')<input type="hidden" name="{{ $key }}{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">@endif @endforeach
                            @endforeach
                            @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                            <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}">
                            <label class="block text-xs font-semibold uppercase tracking-[0.14em] text-slate-500" for="{{ $resource }}-per-page">Rows per page</label>
                            <select id="{{ $resource }}-per-page" name="per_page" class="crm-select-dense" @change="setPerPage($event)">@foreach ($perPageOptions as $option)<option value="{{ $option }}" @selected($perPage === $option)>{{ $option }}</option>@endforeach</select>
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
        <div class="crm-print-exclude flex gap-2 overflow-x-auto border-b border-slate-200 bg-slate-50 px-3 py-2">@foreach ($activeFilters as $filter)<span class="crm-chip shrink-0">{{ $filter }}</span>@endforeach<a href="{{ route($routeName, $clearParams) }}" class="crm-chip shrink-0 hover:bg-white">Clear</a></div>
    @endif

    <div class="crm-table-region relative">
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

        @if ($bulkRecruiterUrl)
            <div x-show="selectionCount() > 0 && bulkRecruiterOpen" x-transition.opacity.scale @click.outside="bulkRecruiterOpen = false" class="crm-print-exclude absolute inset-x-3 bottom-20 z-30 mx-auto max-w-sm rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-700 shadow-2xl shadow-slate-950/20 sm:left-1/2 sm:right-auto sm:w-96 sm:-translate-x-1/2" style="display: none;">
                <form class="space-y-3" @submit.prevent="submitBulkRecruiter($refs.bulkRecruiterSelect.value)">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Assign {{ $bulkAssigneeLabel }}</p>
                        <p class="mt-1 text-xs text-slate-500"><span x-text="selectionCountText()"></span> selected {{ $bulkRecordLabel }} will be updated.</p>
                    </div>
                    <select x-ref="bulkRecruiterSelect" class="crm-select-dense" required>
                        <option value="" disabled selected>Choose {{ str($bulkAssigneeLabel)->lower() }}</option>
                        <option value="__unassigned">Unassigned</option>
                        @foreach ($bulkRecruiterOptions as $recruiter)
                            <option value="{{ $recruiter->id }}">{{ $recruiter->name }}</option>
                        @endforeach
                    </select>
                    <div class="flex items-center justify-between gap-2">
                        <button type="button" class="text-sm font-semibold text-slate-500 hover:text-slate-900" @click="bulkRecruiterOpen = false">Cancel</button>
                        <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Assign</button>
                    </div>
                </form>
            </div>
        @endif

        @if ($bulkStageUrl)
            <template x-teleport="body">
            <div x-show="selectionCount() > 0 && bulkStageOpen" x-transition.opacity class="crm-print-exclude fixed inset-0 z-50 flex items-center justify-center bg-slate-950/30 p-4" style="display: none;" @click.self="bulkStageOpen = false">
                <div class="w-full max-w-sm rounded-2xl border border-sky-200 bg-white p-4 text-sm text-slate-700 shadow-2xl shadow-slate-950/20">
                    <form class="space-y-3" @submit.prevent="submitBulkStage($refs.bulkStageSelect.value)">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-sky-600">Change Stage</p>
                            <p class="mt-1 text-xs text-slate-500"><span x-text="selectionCountText()"></span> selected recruits will move to the selected stage.</p>
                        </div>
                        <label class="block">
                            <span class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Stage</span>
                            <select x-ref="bulkStageSelect" class="crm-select-dense mt-1" required>
                                <option value="" disabled selected>Choose stage</option>
                                @foreach ($bulkStageOptions as $stage)
                                    <option value="{{ is_object($stage) ? $stage->id : $stage }}">{{ is_object($stage) ? $stage->name : $stage }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="flex items-center justify-between gap-2">
                            <button type="button" class="text-sm font-semibold text-slate-500 hover:text-slate-900" @click="bulkStageOpen = false">Cancel</button>
                            <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Change stage</button>
                        </div>
                    </form>
                </div>
            </div>
            </template>
        @endif

        @if ($bulkDeactivateUrl)
            <template x-teleport="body">
            <div x-show="selectionCount() > 0 && bulkDeactivateOpen" x-transition.opacity class="crm-print-exclude fixed inset-0 z-50 flex items-center justify-center bg-slate-950/30 p-4" style="display: none;" @click.self="bulkDeactivateOpen = false">
                <div class="w-full max-w-sm rounded-2xl border border-red-200 bg-white p-4 text-sm text-slate-700 shadow-2xl shadow-slate-950/20">
                    <form class="space-y-3" x-data="{ inactiveReason: '' }" @submit.prevent="submitBulkDeactivate(inactiveReason)">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-red-600">Deactivate Recruits</p>
                            <p class="mt-1 text-xs text-slate-500"><span x-text="selectionCountText()"></span> selected recruits will be hidden from active Recruiting.</p>
                        </div>
                        <label class="block">
                            <span class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Reason</span>
                            <select x-ref="bulkInactiveReason" x-model="inactiveReason" class="crm-select-dense mt-1" required>
                                <option value="" disabled selected>Choose reason</option>
                                @foreach ($bulkInactiveReasons as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div x-show="inactiveReason === @js(App\Models\RecruitingProfile::DELETE_PROFILE_REASON)" x-transition class="rounded-xl border border-red-200 bg-red-50 p-3 text-xs leading-5 text-red-800" style="display: none;">
                            <p class="font-semibold text-red-950">This permanently deletes the selected recruiting profiles.</p>
                            <p class="mt-1">Use this only for people who never should have been considered recruits. Recruiting history stored on the profile will not be kept.</p>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <button type="button" class="text-sm font-semibold text-slate-500 hover:text-slate-900" @click="bulkDeactivateOpen = false">Cancel</button>
                            <button type="submit" class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm shadow-red-950/10 transition hover:bg-red-700">Deactivate</button>
                        </div>
                    </form>
                </div>
            </div>
            </template>
        @endif

        <div x-show="selectionCount() > 0" x-transition.opacity.scale @click.outside="bulkActionsOpen = false" class="crm-print-exclude absolute inset-x-3 bottom-5 z-30 flex items-center justify-between gap-3 rounded-2xl border border-cyan-300/40 bg-slate-950 px-3 py-2 text-sm text-white shadow-2xl shadow-slate-950/30 ring-1 ring-cyan-300/30 sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 sm:rounded-full" style="display: none;">
            <span class="inline-flex items-center gap-2 whitespace-nowrap font-semibold"><span class="rounded-full bg-cyan-400 px-2 py-0.5 text-xs text-slate-950" x-text="selectionCountText()"></span> selected</span>
            <div class="relative flex items-center gap-3 whitespace-nowrap" aria-live="polite">
                <button type="button" class="font-semibold text-cyan-100 hover:text-white" @click="bulkActionsOpen = !bulkActionsOpen">Actions</button>
                <div x-show="bulkActionsOpen" x-transition class="absolute bottom-full right-0 mb-2 w-52 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 text-left text-sm text-slate-700 shadow-xl" style="display: none;">
                    @if ($bulkRecruiterUrl)
                        <button type="button" class="block w-full px-3 py-2 text-left font-semibold hover:bg-slate-50" @click="bulkRecruiterOpen = true; bulkActionsOpen = false">Assign {{ str($bulkAssigneeLabel)->lower() }}</button>
                    @endif
                    @if ($bulkStageUrl)
                        <button type="button" class="block w-full px-3 py-2 text-left font-semibold hover:bg-slate-50" @click="bulkStageOpen = true; bulkActionsOpen = false">Change stage</button>
                    @endif
                    @if ($bulkDeactivateUrl)
                        <button type="button" class="block w-full px-3 py-2 text-left font-semibold text-red-700 hover:bg-red-50" @click="bulkDeactivateOpen = true; bulkActionsOpen = false">Deactivate recruits</button>
                    @endif
                    @if ($bulkRemoveUrl)
                        <button type="button" class="block w-full px-3 py-2 text-left font-semibold text-red-700 hover:bg-red-50" @click="submitBulkRemove()">Remove from campaign</button>
                    @endif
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

        <div x-show="columnsOpen" x-transition @click.outside="columnsOpen = false" class="crm-print-exclude crm-popover right-3 top-2 w-72" style="display: none;">
            <form method="GET" action="{{ route($routeName) }}" class="p-3">
                @foreach ($filters as $key => $value)
                    @foreach ((array) $value as $item)@if ($item !== '')<input type="hidden" name="{{ $key }}{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">@endif @endforeach
                @endforeach
                <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                <div class="mb-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Visible columns</div>
                <div class="max-h-80 space-y-1 overflow-y-auto">@foreach ($availableColumns as $key => $label)<label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"><input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, $selectedColumns, true)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">{{ $label }}</label>@endforeach</div>
                <button class="mt-3 w-full justify-center crm-button-primary" type="submit">Apply columns</button>
            </form>
        </div>

        <div x-ref="scrollContainer" class="crm-table-wrap" :class="selectionCount() > 0 ? 'pb-16' : ''">
            <table class="crm-data-table w-full">
                <thead>
                    <tr>
                        <th class="crm-print-selection w-10"><input type="checkbox" @change="toggleVisibleRows($event)" class="bulk-select-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></th>
                        @foreach ($selectedColumns as $key)
                            @php
                                $label = $availableColumns[$key];
                                $isSorted = $sort['column'] === $key;
                                $dateFirstSortColumns = ['last_communication', 'last_contacted_at', 'last_engagement_at', 'updated_at', 'created_at'];
                                $nextDirection = $isSorted && $sort['direction'] === 'asc' ? 'desc' : ($isSorted ? 'asc' : (in_array($key, $dateFirstSortColumns, true) ? 'desc' : 'asc'));
                                $sortUrl = route($routeName, array_merge(request()->except('page'), ['sort' => $key, 'direction' => $nextDirection]));
                                $isCenteredContactIcon = $resource === 'recruiting' && in_array($key, ['phone', 'email'], true);
                            @endphp
                            <th @class(['crm-sticky-col' => $key === 'name'])>
                                @if (array_key_exists($key, $sortableColumns))
                                    <a href="{{ $sortUrl }}" @class(['crm-sort-header-link hover:text-slate-900', 'justify-center' => $isCenteredContactIcon])>
                                        @if ($resource === 'recruiting' && $key === 'phone')
                                            <x-lucide-phone class="h-3.5 w-3.5" /> <span class="sr-only">{{ $label }}</span>
                                        @elseif ($resource === 'recruiting' && $key === 'email')
                                            <x-lucide-mail class="h-3.5 w-3.5" /> <span class="sr-only">{{ $label }}</span>
                                        @else
                                            {{ $label }}
                                        @endif
                                        @if ($isSorted)
                                            <x-sort-direction-icon :direction="$sort['direction']" />
                                        @endif
                                    </a>
                                @else
                                    @if ($resource === 'recruiting' && $key === 'phone')
                                        <span class="inline-flex w-full justify-center"><x-lucide-phone class="h-3.5 w-3.5" /><span class="sr-only">{{ $label }}</span></span>
                                    @elseif ($resource === 'recruiting' && $key === 'email')
                                        <span class="inline-flex w-full justify-center"><x-lucide-mail class="h-3.5 w-3.5" /><span class="sr-only">{{ $label }}</span></span>
                                    @else
                                        {{ $label }}
                                    @endif
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody id="{{ $rowsId }}">
                    @if ($records->count() > 0)
                        {{ $slot }}
                    @else
                        <tr><td colspan="{{ $visibleColumnCount }}" class="px-4 py-8 text-center text-sm text-slate-500">{{ $emptyMessage }}</td></tr>
                    @endif
                </tbody>
            </table>

            <div id="{{ $rowsId }}-pagination" data-next-url="{{ $records->nextPageUrl() }}" data-total="{{ $records->total() }}" data-from="{{ $records->firstItem() ?? 0 }}" data-to="{{ $records->lastItem() ?? 0 }}"></div><div x-ref="sentinel" class="crm-print-exclude h-8"></div><div x-show="loading" class="crm-print-exclude border-t border-slate-200 bg-slate-50 px-4 py-3 text-center text-sm font-medium text-slate-600" style="display: none;">Loading more {{ $loadingLabel }}...</div><div x-show="error" class="crm-print-exclude border-t border-red-200 bg-red-50 px-4 py-3 text-center text-sm font-medium text-red-700" style="display: none;">Could not load more {{ $loadingLabel }}. <button type="button" @click="loadMore()" class="font-semibold underline">Retry</button></div>
        </div>
    </div>

    <div id="filter-drawer" class="crm-print-exclude"></div>
</section>
