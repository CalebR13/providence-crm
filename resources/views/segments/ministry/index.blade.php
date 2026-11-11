<x-segment-page
    segment-name="Ministry"
    segment-description="Pastors, assistants, church workers, youth contacts, and ministry prospects."
    :table-shell="true"
    :create-href="route('people.create', ['profile' => 'ministry'])"
    create-type="ministry"
    :create-drawer-href="route('people.drawer.create', ['profile' => 'ministry'])"
    create-drawer-key="people.create.ministry"
>
    @php
        $selectedTagNames = $tagOptions->whereIn('id', collect($filters['tag_ids'])->map(fn ($id) => (int) $id))->pluck('name');
        $roleLabel = $filters['ministry_role'] !== ''
            ? (App\Models\Person::MINISTRY_ROLE_OPTIONS[$filters['ministry_role']] ?? $filters['ministry_role'])
            : null;
        $selectedChurchNames = collect($filters['home_church_ids'])
            ->map(fn ($id) => optional($selectedChurches->get((int) $id))->display_name)
            ->filter()
            ->values();
        $churchLabel = $selectedChurchNames->isNotEmpty()
            ? str($selectedChurchNames->first())->limit(24).($selectedChurchNames->count() > 1 ? ' +'.($selectedChurchNames->count() - 1) : '')
            : match ($filters['church_status']) {
                'has' => 'Has Church',
                'none' => 'No Church',
                default => null,
            };
        $stateLabel = $filters['states'] !== []
            ? collect($filters['states'])->take(1)->join(', ').(count($filters['states']) > 1 ? ' +'.(count($filters['states']) - 1) : '')
            : null;
        $tagLabel = $selectedTagNames->isNotEmpty()
            ? $selectedTagNames->take(1)->join(', ').($selectedTagNames->count() > 1 ? ' +'.($selectedTagNames->count() - 1) : '')
            : null;
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $roleLabel ? 'Role: '.$roleLabel : null,
            $selectedChurchNames->isNotEmpty() ? 'Church: '.$selectedChurchNames->join(', ') : null,
            $selectedChurchNames->isEmpty() && $filters['church_status'] === 'has' ? 'Church: Has Church' : null,
            $selectedChurchNames->isEmpty() && $filters['church_status'] === 'none' ? 'Church: No Church' : null,
            $filters['states'] !== [] ? 'State: '.collect($filters['states'])->join(', ') : null,
            $filters['missing_contact'] === 'yes' ? 'Missing contact' : null,
            $selectedTagNames->isNotEmpty() ? 'Tags: '.$selectedTagNames->join(', ') : null,
        ])->filter()->values();
    @endphp

    <div class="grid grid-cols-[repeat(auto-fit,minmax(7.5rem,1fr))] gap-2">
        @include('segments._metric-card', ['label' => 'Ministry profiles', 'value' => $stats['ministry_people'], 'href' => route('segments.ministry.index')])
        @include('segments._metric-card', ['label' => 'Missing church', 'value' => $stats['missing_home_church'], 'href' => route('segments.ministry.index', array_filter(array_merge(request()->except('page'), ['church_status' => 'none'])))])
        @include('segments._metric-card', ['label' => 'Missing contact', 'value' => $stats['missing_contact'], 'href' => route('segments.ministry.index', array_filter(array_merge(request()->except('page'), ['missing_contact' => 'yes'])))])
        @foreach ($roleCounts as $role)
            @include('segments._metric-card', ['label' => $role['label'], 'value' => $role['count'], 'href' => $role['href']])
        @endforeach
    </div>

    <x-flash-message />

    <x-segments.table
        rows-id="ministry-rows"
        :records="$people"
        route-name="segments.ministry.index"
        resource="{{ $resource }}"
        result-label="ministry people"
        search-placeholder="Search ministry people..."
        empty-message="No ministry people match the current filters."
        :filters="$filters"
        :active-filters="collect()"
        print-title="Ministry"
        print-description="Pastors, assistants, church workers, youth contacts, and ministry prospects."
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
        bulk-email-url="{{ route('segments.ministry.bulk-emails') }}"
        bulk-export-url="{{ route('segments.ministry.bulk-export') }}"
        bulk-apply-tag-url="{{ route('segments.ministry.bulk-apply-tag') }}"
        bulk-broadcast-url="{{ route('segments.ministry.bulk-broadcast') }}"
        bulk-campaign-url="{{ route('segments.ministry.bulk-campaign') }}"
        :campaign-enrollment-campaigns="$campaignEnrollmentCampaigns"
        :campaign-enrollment-callers="$campaignEnrollmentCallers"
        :bulk-tag-options="$tagOptions"
        filter-drawer-url="{{ route('segments.ministry.filters', request()->query()) }}"
        create-url="{{ route('people.create', ['profile' => 'ministry']) }}"
        create-drawer-url="{{ route('people.drawer.create', ['profile' => 'ministry']) }}"
        create-drawer-key="people.create.ministry"
        loading-label="ministry people"
    >
        <x-slot name="filtersBar">
            <form
                method="GET"
                action="{{ route('segments.ministry.index') }}"
                x-data='{
                    open: null,
                    toggle(panel) {
                        const opening = this.open !== panel;
                        this.open = opening ? panel : null;

                        if (opening && panel === "church") {
                            this.$nextTick(() => document.body.dispatchEvent(new CustomEvent("load-ministry-church-options")));
                        }
                    }
                }'
                @keydown.escape.window="open = null"
                class="flex flex-wrap items-center gap-2"
            >
                <input type="hidden" name="search" value="{{ $filters['search'] }}">
                @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">

                <div class="relative" @click.outside="open === 'role' && (open = null)">
                    <button type="button" @click="toggle('role')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $roleLabel])>
                        Role{{ $roleLabel ? ': '.$roleLabel : '' }}
                    </button>
                    <div x-show="open === 'role'" x-transition x-data='{ ministryRole: @json($filters['ministry_role']) }' class="crm-popover w-72 p-0" style="display: none;">
                        <div class="grid gap-3 p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Role</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="ministryRole === ''" @click="ministryRole = ''">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <select name="ministry_role" x-model="ministryRole" class="crm-select-dense">
                                <option value="">All ministry roles</option>
                                @foreach (App\Models\Person::MINISTRY_ROLE_OPTIONS as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['ministry_role'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'church' && (open = null)">
                    <button type="button" @click="toggle('church')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedChurchNames->isNotEmpty() || $filters['church_status'] !== ''])>
                        Church{{ $churchLabel ? ': '.$churchLabel : '' }}
                    </button>
                    <div x-show="open === 'church'" x-transition class="crm-popover w-[30rem] p-0" style="display: none;">
                        <div class="max-h-[26rem] overflow-y-auto p-3">
                            <div
                                hx-get="{{ route('segments.ministry.church-options', request()->query()) }}"
                                hx-trigger="load-ministry-church-options from:body once"
                                hx-swap="innerHTML"
                            >
                                <input type="hidden" name="church_status" value="{{ $filters['church_status'] }}">
                                @foreach ($filters['home_church_ids'] as $churchId)
                                    <input type="hidden" name="home_church_ids[]" value="{{ $churchId }}">
                                @endforeach
                                <p class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-500">Open the church filter to load churches with ministry people.</p>
                            </div>
                        </div>
                        <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50 px-4 py-3">
                            <button type="button" class="text-sm font-semibold text-slate-500 transition hover:text-sky-700" @click="window.dispatchEvent(new CustomEvent('clear-ministry-churches'))">Clear</button>
                            <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'state' && (open = null)">
                    <button type="button" @click="toggle('state')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['states'] !== []])>
                        State{{ $stateLabel ? ': '.$stateLabel : '' }}
                    </button>
                    <div x-show="open === 'state'" x-transition x-data='{ selectedStates: @json(collect($filters['states'])->values()) }' class="crm-popover w-64 p-0" style="display: none;">
                        <div class="max-h-[26rem] overflow-y-auto p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span id="ministry-state-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Church State</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="selectedStates.length === 0" @click="selectedStates = []">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <div role="group" aria-labelledby="ministry-state-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                                @forelse ($states as $state)
                                    <label data-value="{{ $state }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedStates.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'">
                                        <input type="checkbox" name="states[]" value="{{ $state }}" x-model="selectedStates" @checked(collect($filters['states'])->contains($state)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        <span>{{ $state }}</span>
                                    </label>
                                @empty
                                    <p class="px-3 py-2.5 text-sm text-slate-500">No church states available.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'contact' && (open = null)">
                    <button type="button" @click="toggle('contact')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['missing_contact'] === 'yes'])>
                        Contact{{ $filters['missing_contact'] === 'yes' ? ': Missing' : '' }}
                    </button>
                    <div x-show="open === 'contact'" x-transition x-data='{ missingContact: @json($filters['missing_contact']) }' class="crm-popover w-72 p-0" style="display: none;">
                        <div class="grid gap-3 p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Contact</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="missingContact === ''" @click="missingContact = ''">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <select name="missing_contact" x-model="missingContact" class="crm-select-dense">
                                <option value="">All ministry people</option>
                                <option value="yes" @selected($filters['missing_contact'] === 'yes')>Missing email and phone</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'tags' && (open = null)">
                    <button type="button" @click="toggle('tags')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedTagNames->isNotEmpty()])>
                        Tags{{ $tagLabel ? ': '.$tagLabel : '' }}
                    </button>
                    <div x-show="open === 'tags'" x-transition x-data='{ selectedTags: @json(collect($filters['tag_ids'])->map(fn ($id) => (string) $id)->values()) }' class="crm-popover w-[28rem] p-0" style="display: none;">
                        <div class="max-h-[26rem] overflow-y-auto p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span id="ministry-tags-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Tags</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="selectedTags.length === 0" @click="selectedTags = []">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <div role="group" aria-labelledby="ministry-tags-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                                @forelse ($tagOptions as $tag)
                                    <label data-value="{{ $tag->id }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedTags.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'">
                                        <input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" x-model="selectedTags" @checked(collect($filters['tag_ids'])->map(fn ($id) => (string) $id)->contains((string) $tag->id)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        <span>{{ $tag->name }}</span>
                                    </label>
                                @empty
                                    <p class="px-3 py-2.5 text-sm text-slate-500">No tags available.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                @if ($activeFilters->isNotEmpty())
                    <a href="{{ route('segments.ministry.index', ['per_page' => $perPage, 'columns' => $selectedColumns, 'sort' => $sort['column'], 'direction' => $sort['direction']]) }}" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 shadow-sm shadow-slate-950/5 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900">
                        <x-lucide-x class="h-3.5 w-3.5 text-slate-400" />
                        Clear
                    </a>
                @endif
            </form>
        </x-slot>

        @foreach ($people as $person)
            @include('segments.ministry._row', ['person' => $person])
        @endforeach
    </x-segments.table>
</x-segment-page>
