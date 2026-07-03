<x-segment-page segment-name="Recruiting" segment-description="Prospect pipeline workspace optimized for scanning and follow-up." :table-shell="true">
    @php
        $selectedMajors = collect($filters['majors'])->push($filters['major'])->filter()->unique()->values();
        $selectedTagNames = $tagOptions->whereIn('id', collect($filters['tag_ids'])->map(fn ($id) => (int) $id))->pluck('name');
        $contactFilter = match (true) {
            $filters['has_email'] === 'yes' && $filters['has_phone'] === 'yes' => 'complete_contact',
            $filters['has_email'] === 'no' && $filters['has_phone'] === 'no' => 'missing_both',
            $filters['has_email'] === 'yes' => 'has_email',
            $filters['has_email'] === 'no' => 'missing_email',
            $filters['has_phone'] === 'yes' => 'has_phone',
            $filters['has_phone'] === 'no' => 'missing_phone',
            default => '',
        };
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['interest_level'] !== '' ? 'Stage: '.$filters['interest_level'] : null,
            $filters['recruited_church_id'] !== '' ? 'Church: '.optional($selectedChurches->get((int) $filters['recruited_church_id']))->display_name : null,
            $filters['hs_grad_year'] !== '' ? 'HS: '.$filters['hs_grad_year'] : null,
            $filters['grade_min'] !== '' || $filters['grade_max'] !== '' ? 'Grade: '.($filters['grade_min'] ?: '1').' - '.($filters['grade_max'] ?: '12') : null,
            $filters['age_min'] !== '' || $filters['age_max'] !== '' ? 'Age: '.($filters['age_min'] ?: '0').' - '.($filters['age_max'] ?: 'any') : null,
            $filters['gender'] !== '' ? 'Gender: '.str($filters['gender'])->title() : null,
            $filters['origin'] !== '' ? 'Origin: '.str($filters['origin'])->replace('_', ' ')->title() : null,
            $selectedMajors->isNotEmpty() ? 'Majors: '.$selectedMajors->join(', ') : null,
            $selectedTagNames->isNotEmpty() ? 'Tags: '.$selectedTagNames->join(', ') : null,
            $contactFilter === 'complete_contact' ? 'Has email and phone' : null,
            $contactFilter === 'missing_both' ? 'Missing contact' : null,
            $contactFilter === 'has_email' ? 'Has email' : null,
            $contactFilter === 'missing_email' ? 'Missing email' : null,
            $contactFilter === 'has_phone' ? 'Has phone' : null,
            $contactFilter === 'missing_phone' ? 'Missing phone' : null,
        ])->filter()->values();
    @endphp

    <div class="grid grid-cols-[repeat(auto-fit,minmax(7.5rem,1fr))] gap-2">
        @include('segments._metric-card', ['label' => 'Prospects', 'value' => $stats['recruiting_people']])
        @include('segments._metric-card', [
            'label' => 'Missing contact',
            'value' => $stats['missing_contact'],
            'href' => route('recruiting.index', ['has_email' => 'no', 'has_phone' => 'no']),
        ])
        @foreach ($pipeline as $level)
            @include('segments._metric-card', [
                'label' => $level['level'],
                'value' => $level['count'],
                'href' => route('recruiting.index', array_filter(array_merge(request()->except('page'), ['interest_level' => $level['level']]))),
            ])
        @endforeach
    </div>

    <x-flash-message />

    <x-segments.table
        rows-id="recruiting-rows"
        :records="$people"
        route-name="recruiting.index"
        resource="{{ $resource }}"
        result-label="prospects"
        search-placeholder="Search prospects..."
        empty-message="No prospects match the current filters."
        :filters="$filters"
        :active-filters="collect()"
        :available-columns="$availableColumns"
        :selected-columns="$selectedColumns"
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
        bulk-email-url="{{ route('recruiting.bulk-emails') }}"
        bulk-export-url="{{ route('recruiting.bulk-export') }}"
        filter-drawer-url="{{ route('recruiting.filters', request()->query()) }}"
        loading-label="prospects"
    >
        <x-slot name="filtersBar">
            <form
                method="GET"
                action="{{ route('recruiting.index') }}"
                x-data='{
                    timer: null,
                    open: null,
                    contact: @json($contactFilter),
                    toggle(panel) {
                        this.open = this.open === panel ? null : panel;
                    },
                    submitSoon() {
                        clearTimeout(this.timer);
                        this.timer = setTimeout(() => this.$el.requestSubmit(), 180);
                    }
                }'
                @change="submitSoon()"
                @multi-select-change="submitSoon()"
                @search-select-selected="submitSoon()"
                @keydown.escape.window="open = null"
                class="flex flex-wrap items-center gap-2"
            >
                <input type="hidden" name="search" value="{{ $filters['search'] }}">
                @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                <input type="hidden" name="has_email" :value="contact === 'complete_contact' || contact === 'has_email' ? 'yes' : (contact === 'missing_both' || contact === 'missing_email' ? 'no' : '')">
                <input type="hidden" name="has_phone" :value="contact === 'complete_contact' || contact === 'has_phone' ? 'yes' : (contact === 'missing_both' || contact === 'missing_phone' ? 'no' : '')">

                <div class="relative" @click.outside="open === 'stage' && (open = null)">
                    <button type="button" @click="toggle('stage')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['interest_level'] !== ''])>
                        Stage{{ $filters['interest_level'] !== '' ? ': '.$filters['interest_level'] : '' }}
                    </button>
                    <div x-show="open === 'stage'" x-transition class="crm-popover w-64 p-3" style="display: none;">
                        <x-input-label for="recruiting_stage_filter" :value="'Stage'" />
                        <select id="recruiting_stage_filter" name="interest_level" class="crm-select-dense mt-1">
                            <option value="">Any stage</option>
                            @foreach (App\Models\Person::INTEREST_LEVELS as $level)<option value="{{ $level }}" @selected($filters['interest_level'] === $level)>{{ $level }}</option>@endforeach
                        </select>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'contact' && (open = null)">
                    <button type="button" @click="toggle('contact')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $contactFilter !== ''])>
                        @switch($contactFilter)
                            @case('complete_contact') Contact: Complete @break
                            @case('missing_both') Contact: Missing both @break
                            @case('has_email') Contact: Has email @break
                            @case('missing_email') Contact: Missing email @break
                            @case('has_phone') Contact: Has phone @break
                            @case('missing_phone') Contact: Missing phone @break
                            @default Contact
                        @endswitch
                    </button>
                    <div x-show="open === 'contact'" x-transition class="crm-popover w-72 p-3" style="display: none;">
                        <x-input-label for="recruiting_contact_filter" :value="'Contact info'" />
                        <select id="recruiting_contact_filter" x-model="contact" class="crm-select-dense mt-1">
                            <option value="">Any contact info</option>
                            <option value="complete_contact">Has email and phone</option>
                            <option value="missing_both">Missing email and phone</option>
                            <option value="has_email">Has email</option>
                            <option value="missing_email">Missing email</option>
                            <option value="has_phone">Has phone</option>
                            <option value="missing_phone">Missing phone</option>
                        </select>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'school' && (open = null)">
                    <button type="button" @click="toggle('school')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['hs_grad_year'] !== '' || $filters['grade_min'] !== '' || $filters['grade_max'] !== ''])>
                        School{{ $filters['grade_min'] !== '' || $filters['grade_max'] !== '' ? ': Grade '.($filters['grade_min'] ?: '1').'-'.($filters['grade_max'] ?: '12') : ($filters['hs_grad_year'] !== '' ? ': HS '.$filters['hs_grad_year'] : '') }}
                    </button>
                    <div x-show="open === 'school'" x-transition class="crm-popover w-80 p-3" style="display: none;">
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Grade from</span>
                                <select name="grade_min" class="crm-select-dense mt-1">
                                    <option value="">Any</option>
                                    @foreach (range(1, 12) as $grade)<option value="{{ $grade }}" @selected($filters['grade_min'] === (string) $grade)>{{ $grade }}</option>@endforeach
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Grade to</span>
                                <select name="grade_max" class="crm-select-dense mt-1">
                                    <option value="">Any</option>
                                    @foreach (range(1, 12) as $grade)<option value="{{ $grade }}" @selected($filters['grade_max'] === (string) $grade)>{{ $grade }}</option>@endforeach
                                </select>
                            </label>
                            <label class="col-span-2 block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">HS grad year</span>
                                <select name="hs_grad_year" class="crm-select-dense mt-1">
                                    <option value="">Any year</option>
                                    @foreach ($hsGradYears as $year)<option value="{{ $year }}" @selected($filters['hs_grad_year'] === (string) $year)>{{ $year }}</option>@endforeach
                                </select>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'source' && (open = null)">
                    <button type="button" @click="toggle('source')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['origin'] !== '' || $filters['recruited_church_id'] !== ''])>
                        Source{{ $filters['origin'] !== '' ? ': '.str($filters['origin'])->replace('_', ' ')->title() : ($filters['recruited_church_id'] !== '' ? ': Church' : '') }}
                    </button>
                    <div x-show="open === 'source'" x-transition class="crm-popover w-96 p-3" style="display: none;">
                        <div class="space-y-3">
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Origin</span>
                                <select name="origin" class="crm-select-dense mt-1">
                                    <option value="">Any origin</option>
                                    @foreach ($origins as $origin)<option value="{{ $origin }}" @selected($filters['origin'] === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>@endforeach
                                </select>
                            </label>
                            <x-church-search-select name="recruited_church_id" label="Recruited church" :selected="$filters['recruited_church_id']" empty-option="All churches" dense />
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'person' && (open = null)">
                    <button type="button" @click="toggle('person')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['gender'] !== '' || $filters['age_min'] !== '' || $filters['age_max'] !== ''])>
                        Person{{ $filters['gender'] !== '' ? ': '.str($filters['gender'])->title() : ($filters['age_min'] !== '' || $filters['age_max'] !== '' ? ': Age' : '') }}
                    </button>
                    <div x-show="open === 'person'" x-transition class="crm-popover w-80 p-3" style="display: none;">
                        <div class="grid grid-cols-2 gap-3">
                            <label class="col-span-2 block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Gender</span>
                                <select name="gender" class="crm-select-dense mt-1">
                                    <option value="">Any gender</option>
                                    @foreach (App\Models\Person::GENDERS as $gender)<option value="{{ $gender }}" @selected($filters['gender'] === $gender)>{{ str($gender)->title() }}</option>@endforeach
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Age min</span>
                                <input type="number" name="age_min" min="0" max="120" value="{{ $filters['age_min'] }}" class="crm-input-dense mt-1" placeholder="Any" @input.debounce.600ms="submitSoon()">
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Age max</span>
                                <input type="number" name="age_max" min="0" max="120" value="{{ $filters['age_max'] }}" class="crm-input-dense mt-1" placeholder="Any" @input.debounce.600ms="submitSoon()">
                            </label>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'interests' && (open = null)">
                    <button type="button" @click="toggle('interests')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedMajors->isNotEmpty() || $selectedTagNames->isNotEmpty()])>
                        Interests{{ $selectedMajors->isNotEmpty() ? ': '.$selectedMajors->take(1)->join(', ').($selectedMajors->count() > 1 ? ' +'.($selectedMajors->count() - 1) : '') : ($selectedTagNames->isNotEmpty() ? ': Tags '.$selectedTagNames->count() : '') }}
                    </button>
                    <div x-show="open === 'interests'" x-transition class="crm-popover w-[28rem] p-3" style="display: none;">
                        <div class="grid gap-3">
                            <x-multi-select-combobox name="majors" label="Majors" :options="$majors" :selected="$selectedMajors" placeholder="Any major" />
                            <x-multi-select-combobox name="tag_ids" label="Tags" :options="$tagOptions->map(fn ($tag) => ['value' => $tag->id, 'label' => $tag->name])->all()" :selected="$filters['tag_ids']" placeholder="Any tag" />
                        </div>
                    </div>
                </div>

                @if ($activeFilters->isNotEmpty())
                    <a href="{{ route('recruiting.index', ['per_page' => $perPage, 'columns' => $selectedColumns, 'sort' => $sort['column'], 'direction' => $sort['direction']]) }}" class="crm-chip h-9 border transition hover:border-slate-300 hover:bg-white">Clear</a>
                @endif
            </form>
        </x-slot>

        @foreach ($people as $person)
            @include('segments.recruiting._row', ['person' => $person])
        @endforeach
    </x-segments.table>
</x-segment-page>
