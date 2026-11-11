<x-segment-page
    segment-name="Recruiting"
    segment-description="Prospect pipeline workspace optimized for scanning and follow-up."
    :table-shell="true"
    :create-href="route('recruiting.intake.create')"
    create-type="recruit"
    :create-drawer-href="route('recruiting.intake.drawer.create')"
    create-drawer-key="recruiting.intake.create"
>
    @php
        $selectedMajors = collect($filters['majors'])->push($filters['major'])->filter()->unique()->values();
        $selectedTagNames = $tagOptions->whereIn('id', collect($filters['tag_ids'])->map(fn ($id) => (int) $id))->pluck('name');
        $majorLabel = $selectedMajors->isNotEmpty()
            ? $selectedMajors->take(1)->join(', ').($selectedMajors->count() > 1 ? ' +'.($selectedMajors->count() - 1) : '')
            : null;
        $tagLabel = $selectedTagNames->isNotEmpty()
            ? $selectedTagNames->take(1)->join(', ').($selectedTagNames->count() > 1 ? ' +'.($selectedTagNames->count() - 1) : '')
            : null;
        $selectedStages = collect($filters['interest_levels']);
        $selectedStageLabels = $selectedStages
            ->map(fn ($stage) => $stage === $missingStageFilterValue ? 'No stage' : $stage)
            ->values();
        $stageFilterOptions = collect(App\Models\Person::INTEREST_LEVELS)
            ->map(fn ($stage) => ['value' => $stage, 'label' => $stage])
            ->push(['value' => $missingStageFilterValue, 'label' => 'No stage'])
            ->values();
        $selectedGradYears = collect($filters['hs_grad_years'])->sortDesc()->values();
        $selectedGradYearGroups = collect($filters['hs_grad_year_groups']);
        $selectedGradYearGroupLabels = $selectedGradYearGroups
            ->map(fn ($group) => $hsGradYearGroupOptions[$group] ?? null)
            ->filter()
            ->values();
        $selectedOrigins = collect($filters['origins']);
        $selectedChurchNames = collect($filters['home_church_ids'])
            ->map(fn ($id) => optional($selectedChurches->get((int) $id))->display_name)
            ->filter()
            ->values();
        $selectedRecruiterValues = collect($filters['recruiter_ids'])->map(fn ($id) => (string) $id)->values();
        $unassignedRecruiterSelected = $selectedRecruiterValues->contains($unassignedRecruiterFilterValue);
        $selectedRecruiterNames = $selectedRecruiterValues
            ->reject(fn ($id) => $id === $unassignedRecruiterFilterValue)
            ->map(fn ($id) => optional($selectedRecruiters->get((int) $id))->name)
            ->filter()
            ->values();
        $selectedRecruiterLabels = collect($unassignedRecruiterSelected ? ['Unassigned'] : [])
            ->merge($selectedRecruiterNames)
            ->values();
        $recruiterFilterOptions = collect([['value' => $unassignedRecruiterFilterValue, 'label' => 'Unassigned']])
            ->merge($recruiterOptions->map(fn ($recruiter) => ['value' => (string) $recruiter->id, 'label' => $recruiter->name]))
            ->values();
        $churchLabel = $selectedChurchNames->isNotEmpty()
            ? str($selectedChurchNames->first())->limit(24).($selectedChurchNames->count() > 1 ? ' +'.($selectedChurchNames->count() - 1) : '')
            : match ($filters['church_status']) {
                'has' => 'Has Church',
                'none' => 'No Church',
                default => null,
            };
        $recruiterLabel = match (true) {
            $selectedRecruiterLabels->isNotEmpty() => str($selectedRecruiterLabels->first())->limit(24).($selectedRecruiterLabels->count() > 1 ? ' +'.($selectedRecruiterLabels->count() - 1) : ''),
            $filters['recruiter_status'] === 'assigned' => 'Assigned',
            default => null,
        };
        $selectedGradeLabels = $selectedGradYears->map(function ($year) use ($gradYearGradeHints) {
            $hint = $gradYearGradeHints[(int) $year] ?? null;

            return $hint ? $hint.' ('.$year.')' : 'HS '.$year;
        })->merge($selectedGradYearGroupLabels)->values();
        $gradeLabel = $selectedGradeLabels->isNotEmpty()
            ? $selectedGradeLabels->take(1)->join(', ').($selectedGradeLabels->count() > 1 ? ' +'.($selectedGradeLabels->count() - 1) : '')
            : null;
        $originLabel = $selectedOrigins->isNotEmpty()
            ? str($selectedOrigins->first())->replace('_', ' ')->title().($selectedOrigins->count() > 1 ? ' +'.($selectedOrigins->count() - 1) : '')
            : null;
        $contactFilter = match (true) {
            $filters['has_email'] === 'yes' && $filters['has_phone'] === 'yes' => 'complete_contact',
            $filters['has_email'] === 'no' && $filters['has_phone'] === 'no' => 'missing_both',
            $filters['has_email'] === 'yes' => 'has_email',
            $filters['has_email'] === 'no' => 'missing_email',
            $filters['has_phone'] === 'yes' => 'has_phone',
            $filters['has_phone'] === 'no' => 'missing_phone',
            default => '',
        };
        $communicationStatusLabels = [
            'has' => 'Has comms',
            'never' => 'Never contacted',
            'stale_14' => 'No comms 14+ days',
            'stale_30' => 'No comms 30+ days',
        ];
        $communicationStatusLabel = $communicationStatusLabels[$filters['communication_status']] ?? null;
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $selectedStageLabels->isNotEmpty() ? 'Stage: '.$selectedStageLabels->join(', ') : null,
            $selectedChurchNames->isNotEmpty() ? 'Church: '.$selectedChurchNames->join(', ') : null,
            $selectedChurchNames->isEmpty() && $filters['church_status'] === 'has' ? 'Church: Has Church' : null,
            $selectedChurchNames->isEmpty() && $filters['church_status'] === 'none' ? 'Church: No Church' : null,
            $recruiterLabel ? 'Recruiter: '.$recruiterLabel : null,
            $selectedGradeLabels->isNotEmpty() ? 'Grade: '.$selectedGradeLabels->join(', ') : null,
            $filters['age_min'] !== '' || $filters['age_max'] !== '' ? 'Age: '.($filters['age_min'] ?: '0').' - '.($filters['age_max'] ?: 'any') : null,
            $filters['gender'] !== '' ? 'Gender: '.str($filters['gender'])->title() : null,
            $selectedOrigins->isNotEmpty() ? 'Origin: '.$selectedOrigins->map(fn ($origin) => str($origin)->replace('_', ' ')->title())->join(', ') : null,
            $selectedMajors->isNotEmpty() ? 'Majors: '.$selectedMajors->join(', ') : null,
            $selectedTagNames->isNotEmpty() ? 'Recruiting Tags: '.$selectedTagNames->join(', ') : null,
            $contactFilter === 'complete_contact' ? 'Has email and phone' : null,
            $contactFilter === 'missing_both' ? 'Missing contact' : null,
            $contactFilter === 'has_email' ? 'Has email' : null,
            $contactFilter === 'missing_email' ? 'Missing email' : null,
            $contactFilter === 'has_phone' ? 'Has phone' : null,
            $contactFilter === 'missing_phone' ? 'Missing phone' : null,
            $communicationStatusLabel ? 'Comms: '.$communicationStatusLabel : null,
        ])->filter()->values();
    @endphp

    <div class="grid grid-cols-[repeat(auto-fit,minmax(7.5rem,1fr))] gap-2">
        @include('segments._metric-card', [
            'label' => 'Prospects',
            'value' => $stats['recruiting_people'],
            'href' => route('recruiting.index', ['per_page' => $perPage, 'columns' => $selectedColumns, 'sort' => $sort['column'], 'direction' => $sort['direction']]),
        ])
        @include('segments._metric-card', [
            'label' => 'Assigned to Me',
            'value' => $stats['assigned_to_me'],
            'href' => route('recruiting.index', ['recruiter_ids' => [request()->user()->id]]),
        ])
        @include('segments._metric-card', [
            'label' => 'Unassigned',
            'value' => $stats['unassigned_recruiter'],
            'href' => route('recruiting.index', ['recruiter_ids' => [$unassignedRecruiterFilterValue]]),
        ])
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
        :active-filters="$activeFilters"
        print-title="Recruiting"
        print-description="Prospect pipeline workspace optimized for scanning and follow-up."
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
        bulk-email-url="{{ route('recruiting.bulk-emails') }}"
        bulk-export-url="{{ route('recruiting.bulk-export') }}"
        bulk-apply-tag-url="{{ route('recruiting.bulk-apply-tag') }}"
        bulk-broadcast-url="{{ route('recruiting.bulk-broadcast') }}"
        :bulk-tag-options="$tagOptions"
        bulk-campaign-url="{{ route('recruiting.bulk-campaign') }}"
        :campaign-enrollment-campaigns="$campaignEnrollmentCampaigns"
        :campaign-enrollment-callers="$campaignEnrollmentCallers"
        bulk-recruiter-url="{{ route('recruiting.bulk-recruiter') }}"
        bulk-stage-url="{{ route('recruiting.bulk-stage') }}"
        :bulk-stage-options="App\Models\Person::INTEREST_LEVELS"
        bulk-deactivate-url="{{ route('recruiting.bulk-deactivate') }}"
        :bulk-inactive-reasons="App\Models\RecruitingProfile::INACTIVE_REASONS"
        :bulk-recruiter-options="$recruiterOptions"
        filter-drawer-url="{{ route('recruiting.filters', request()->query()) }}"
        create-url="{{ route('recruiting.intake.create') }}"
        create-drawer-url="{{ route('recruiting.intake.drawer.create') }}"
        create-drawer-key="recruiting.intake.create"
        loading-label="prospects"
    >
        <x-slot name="filtersBar">
            <form
                method="GET"
                action="{{ route('recruiting.index') }}"
                x-data='{
                    open: null,
                    toggle(panel) {
                        const opening = this.open !== panel;
                        this.open = opening ? panel : null;

                        if (opening && panel === "church") {
                            this.$nextTick(() => document.body.dispatchEvent(new CustomEvent("load-recruiting-church-options")));
                        }
                    }
                }'
                @keydown.escape.window="open = null"
                class="flex flex-wrap items-center gap-2"
            >
                <input type="hidden" name="search" value="{{ $filters['search'] }}">
                @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">

                <div class="relative" @click.outside="open === 'stage' && (open = null)">
                    <button type="button" @click="toggle('stage')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedStages->isNotEmpty()])>
                        Stage{{ $selectedStageLabels->isNotEmpty() ? ': '.$selectedStageLabels->take(1)->join(', ').($selectedStageLabels->count() > 1 ? ' +'.($selectedStageLabels->count() - 1) : '') : '' }}
                    </button>
                    <div x-show="open === 'stage'" x-transition x-data='{ selectedStages: @json($selectedStages->values()) }' class="crm-popover w-72 p-0" style="display: none;">
                        <div class="max-h-[26rem] overflow-y-auto p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span id="recruiting-stage-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Stage</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="selectedStages.length === 0" @click="selectedStages = []">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <div role="group" aria-labelledby="recruiting-stage-filter-label" class="mt-3 overflow-hidden rounded-xl border border-slate-200 bg-white">
                                @foreach ($stageFilterOptions as $stageOption)
                                    <label data-value="{{ $stageOption['value'] }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedStages.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'">
                                        <input type="checkbox" name="interest_levels[]" value="{{ $stageOption['value'] }}" x-model="selectedStages" @checked($selectedStages->contains($stageOption['value'])) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        <span>{{ $stageOption['label'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'communication' && (open = null)">
                    <button type="button" @click="toggle('communication')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $communicationStatusLabel])>
                        Comms{{ $communicationStatusLabel ? ': '.$communicationStatusLabel : '' }}
                    </button>
                    <div x-show="open === 'communication'" x-transition x-data='{ communicationStatus: @json($filters['communication_status']) }' class="crm-popover w-72 p-0" style="display: none;">
                        <div class="grid gap-3 p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Communication</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="communicationStatus === ''" @click="communicationStatus = ''">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <select name="communication_status" x-model="communicationStatus" class="crm-select-dense">
                                <option value="">Any communication</option>
                                @foreach ($communicationStatusLabels as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['communication_status'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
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
                    <div x-show="open === 'contact'" x-transition x-data='{ hasEmail: @json($filters['has_email']), hasPhone: @json($filters['has_phone']) }' class="crm-popover w-72 p-0" style="display: none;">
                        <div class="grid max-h-[26rem] gap-3 overflow-y-auto p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Contact</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="hasEmail === '' && hasPhone === ''" @click="hasEmail = ''; hasPhone = ''">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Email</span>
                                <select name="has_email" x-model="hasEmail" class="crm-select-dense mt-1">
                                    <option value="">Any email status</option>
                                    <option value="yes" @selected($filters['has_email'] === 'yes')>Has email</option>
                                    <option value="no" @selected($filters['has_email'] === 'no')>Missing email</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Phone</span>
                                <select name="has_phone" x-model="hasPhone" class="crm-select-dense mt-1">
                                    <option value="">Any phone status</option>
                                    <option value="yes" @selected($filters['has_phone'] === 'yes')>Has phone</option>
                                    <option value="no" @selected($filters['has_phone'] === 'no')>Missing phone</option>
                                </select>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'grade' && (open = null)">
                    <button type="button" @click="toggle('grade')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedGradeLabels->isNotEmpty()])>
                        Grade{{ $gradeLabel ? ': '.$gradeLabel : '' }}
                    </button>
                    <div x-show="open === 'grade'" x-transition x-data='{ selectedGradYears: @json($selectedGradYears->map(fn ($year) => (string) $year)->values()), selectedGradYearGroups: @json($selectedGradYearGroups->values()) }' class="crm-popover w-80 p-0" style="display: none;">
                        <div class="max-h-[26rem] overflow-y-auto p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span id="recruiting-grade-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Grade</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="selectedGradYears.length === 0 && selectedGradYearGroups.length === 0" @click="selectedGradYears = []; selectedGradYearGroups = []">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <div role="group" aria-labelledby="recruiting-grade-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                                @forelse ($hsGradYears as $year)
                                    @php($gradeHint = $gradYearGradeHints[(int) $year] ?? null)
                                    <label data-value="{{ $year }}" class="flex cursor-pointer items-center justify-between gap-3 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedGradYears.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'">
                                        <span class="flex min-w-0 items-center gap-2">
                                            <input type="checkbox" name="hs_grad_years[]" value="{{ $year }}" x-model="selectedGradYears" @checked($selectedGradYears->contains((int) $year)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                            <span>{{ $year }}</span>
                                        </span>
                                        @if ($gradeHint)
                                            <span class="shrink-0 text-xs font-semibold text-slate-500">{{ $gradeHint }}</span>
                                        @endif
                                    </label>
                                @empty
                                    <p class="px-3 py-2.5 text-sm text-slate-500">No grad years available.</p>
                                @endforelse
                                @foreach ($hsGradYearGroupOptions as $group => $label)
                                    <label data-value="{{ $group }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedGradYearGroups.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'">
                                        <input type="checkbox" name="hs_grad_year_groups[]" value="{{ $group }}" x-model="selectedGradYearGroups" @checked($selectedGradYearGroups->contains($group)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'origin' && (open = null)">
                    <button type="button" @click="toggle('origin')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedOrigins->isNotEmpty()])>
                        Origin{{ $originLabel ? ': '.$originLabel : '' }}
                    </button>
                    <div x-show="open === 'origin'" x-transition x-data='{ selectedOrigins: @json($selectedOrigins->values()) }' class="crm-popover w-72 p-0" style="display: none;">
                        <div class="p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span id="recruiting-origin-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Origin</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="selectedOrigins.length === 0" @click="selectedOrigins = []">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <div role="group" aria-labelledby="recruiting-origin-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                                @foreach ($origins as $origin)
                                    <label data-value="{{ $origin }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedOrigins.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'">
                                        <input type="checkbox" name="origins[]" value="{{ $origin }}" x-model="selectedOrigins" @checked($selectedOrigins->contains($origin)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        <span>{{ str($origin)->replace('_', ' ')->title() }}</span>
                                    </label>
                                @endforeach
                            </div>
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
                                hx-get="{{ route('recruiting.church-options', request()->query()) }}"
                                hx-trigger="load-recruiting-church-options from:body once"
                                hx-swap="innerHTML"
                            >
                                <input type="hidden" name="church_status" value="{{ $filters['church_status'] }}">
                                @foreach ($filters['home_church_ids'] as $churchId)
                                    <input type="hidden" name="home_church_ids[]" value="{{ $churchId }}">
                                @endforeach
                                <p class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-500">Open the church filter to load churches with active recruits.</p>
                            </div>
                        </div>
                        <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50 px-4 py-3">
                            <button type="button" class="text-sm font-semibold text-slate-500 transition hover:text-sky-700" @click="window.dispatchEvent(new CustomEvent('clear-recruiting-churches'))">Clear</button>
                            <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'recruiter' && (open = null)">
                    <button type="button" @click="toggle('recruiter')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $recruiterLabel])>
                        Recruiter{{ $recruiterLabel ? ': '.$recruiterLabel : '' }}
                    </button>
                    <div x-show="open === 'recruiter'" x-transition x-data='{ selectedRecruiters: @json($selectedRecruiterValues) }' class="crm-popover w-72 p-0" style="display: none;">
                        <div class="max-h-[26rem] overflow-y-auto p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span id="recruiting-recruiter-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Recruiter</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="selectedRecruiters.length === 0" @click="selectedRecruiters = []">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <div role="group" aria-labelledby="recruiting-recruiter-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                                @foreach ($recruiterFilterOptions as $recruiterOption)
                                    <label data-value="{{ $recruiterOption['value'] }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedRecruiters.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'">
                                        <input type="checkbox" name="recruiter_ids[]" value="{{ $recruiterOption['value'] }}" x-model="selectedRecruiters" @checked($selectedRecruiterValues->contains($recruiterOption['value'])) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        <span class="truncate">{{ $recruiterOption['label'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'person' && (open = null)">
                    <button type="button" @click="toggle('person')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['gender'] !== '' || $filters['age_min'] !== '' || $filters['age_max'] !== ''])>
                        Person{{ $filters['gender'] !== '' ? ': '.str($filters['gender'])->title() : ($filters['age_min'] !== '' || $filters['age_max'] !== '' ? ': Age' : '') }}
                    </button>
                    <div x-show="open === 'person'" x-transition x-data='{ gender: @json($filters['gender']), ageMin: @json($filters['age_min']), ageMax: @json($filters['age_max']) }' class="crm-popover w-80 p-0" style="display: none;">
                        <div class="grid max-h-[26rem] grid-cols-2 gap-3 overflow-y-auto p-3">
                            <div class="col-span-2 flex items-center justify-between gap-3">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Person</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="gender === '' && ageMin === '' && ageMax === ''" @click="gender = ''; ageMin = ''; ageMax = ''">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <label class="col-span-2 block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Gender</span>
                                <select name="gender" x-model="gender" class="crm-select-dense mt-1">
                                    <option value="">Any gender</option>
                                    @foreach (App\Models\Person::GENDERS as $gender)<option value="{{ $gender }}" @selected($filters['gender'] === $gender)>{{ str($gender)->title() }}</option>@endforeach
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Age min</span>
                                <input type="number" name="age_min" min="0" max="120" x-model="ageMin" class="crm-input-dense mt-1" placeholder="Any">
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Age max</span>
                                <input type="number" name="age_max" min="0" max="120" x-model="ageMax" class="crm-input-dense mt-1" placeholder="Any">
                            </label>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'majors' && (open = null)">
                    <button type="button" @click="toggle('majors')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedMajors->isNotEmpty()])>
                        Majors{{ $majorLabel ? ': '.$majorLabel : '' }}
                    </button>
                    <div x-show="open === 'majors'" x-transition x-data='{ selectedMajors: @json($selectedMajors->values()) }' class="crm-popover w-[28rem] p-0" style="display: none;">
                        <div class="max-h-[26rem] overflow-y-auto p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span id="recruiting-majors-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Majors</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="selectedMajors.length === 0" @click="selectedMajors = []">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <div role="group" aria-labelledby="recruiting-majors-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                                @foreach ($majors as $major)
                                    <label data-value="{{ $major }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedMajors.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'">
                                        <input type="checkbox" name="majors[]" value="{{ $major }}" x-model="selectedMajors" @checked($selectedMajors->contains($major)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        <span>{{ $major }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'tags' && (open = null)">
                    <button type="button" @click="toggle('tags')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedTagNames->isNotEmpty()])>
                        Recruiting Tags{{ $tagLabel ? ': '.$tagLabel : '' }}
                    </button>
                    <div x-show="open === 'tags'" x-transition x-data='{ selectedTags: @json(collect($filters['tag_ids'])->map(fn ($id) => (string) $id)->values()) }' class="crm-popover w-[28rem] p-0" style="display: none;">
                        <div class="max-h-[26rem] overflow-y-auto p-3">
                            <div class="flex items-center justify-between gap-3">
                                <span id="recruiting-tags-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Recruiting Tags</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="selectedTags.length === 0" @click="selectedTags = []">Clear</button>
                                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                                </span>
                            </div>
                            <div role="group" aria-labelledby="recruiting-tags-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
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
                    <a href="{{ route('recruiting.index', ['per_page' => $perPage, 'columns' => $selectedColumns, 'sort' => $sort['column'], 'direction' => $sort['direction']]) }}" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 shadow-sm shadow-slate-950/5 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900">
                        <x-lucide-x class="h-3.5 w-3.5 text-slate-400" />
                        Clear
                    </a>
                @endif
            </form>
        </x-slot>

        @foreach ($people as $person)
            @include('segments.recruiting._row', ['person' => $person])
        @endforeach
    </x-segments.table>
</x-segment-page>
