<x-segment-page
    segment-name="Academic"
    segment-description="Current students, alumni, former students, academic history, and completion status."
    :table-shell="true"
    :create-href="route('people.create', ['profile' => 'academic'])"
    create-type="academic"
    :create-drawer-href="route('people.drawer.create', ['profile' => 'academic'])"
    create-drawer-key="people.create.academic"
>
    @php
        $selectedStudentStatuses = collect($filters['student_statuses']);
        $selectedStudentStatusLabels = $selectedStudentStatuses
            ->map(fn ($status) => $studentStatusOptions[$status] ?? str($status)->replace('_', ' ')->title())
            ->values();
        $selectedTagNames = $tagOptions->whereIn('id', collect($filters['tag_ids'])->map(fn ($id) => (int) $id))->pluck('name');
        $studentStatusLabel = $selectedStudentStatusLabels->isNotEmpty()
            ? $selectedStudentStatusLabels->take(1)->join(', ').($selectedStudentStatusLabels->count() > 1 ? ' +'.($selectedStudentStatusLabels->count() - 1) : '')
            : null;
        $completionStatusLabel = $filters['completion_status'] !== '' ? str($filters['completion_status'])->replace('_', ' ')->title() : null;
        $churchLabel = $filters['home_church_id'] !== '' ? optional($selectedChurches->get((int) $filters['home_church_id']))->display_name : null;
        $tagLabel = $selectedTagNames->isNotEmpty() ? $selectedTagNames->take(1)->join(', ').($selectedTagNames->count() > 1 ? ' +'.($selectedTagNames->count() - 1) : '') : null;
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
            $selectedStudentStatusLabels->isNotEmpty() ? 'Status: '.$selectedStudentStatusLabels->join(', ') : null,
            $completionStatusLabel ? 'Completion: '.$completionStatusLabel : null,
            $filters['missing_completion'] === 'yes' ? 'Missing completion' : null,
            $filters['pbc_grad_year'] !== '' ? 'PBC: '.$filters['pbc_grad_year'] : null,
            $filters['major_studied'] !== '' ? 'Major: '.$filters['major_studied'] : null,
            $churchLabel ? 'Church: '.$churchLabel : null,
            $filters['age_min'] !== '' || $filters['age_max'] !== '' ? 'Age: '.($filters['age_min'] ?: '0').' - '.($filters['age_max'] ?: 'any') : null,
            $filters['gender'] !== '' ? 'Gender: '.str($filters['gender'])->title() : null,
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
        @include('segments._metric-card', ['label' => 'Students', 'value' => $stats['academic_people'], 'href' => route('segments.academic.index')])
        @include('segments._metric-card', ['label' => 'Current students', 'value' => $stats['current_students'], 'href' => route('segments.academic.index', ['student_statuses' => ['current_student']])])
        @include('segments._metric-card', ['label' => 'Onboarding', 'value' => $stats['applications'], 'href' => route('segments.academic.index', ['student_statuses' => ['application_submitted']])])
        @include('segments._metric-card', ['label' => 'Alumni', 'value' => $stats['alumni'], 'href' => route('segments.academic.index', ['student_statuses' => ['alumni']])])
        @include('segments._metric-card', ['label' => 'Missing completion', 'value' => $stats['missing_completion'], 'href' => route('segments.academic.index', ['missing_completion' => 'yes'])])
        @include('segments._metric-card', ['label' => 'Missing contact', 'value' => $stats['missing_contact'], 'href' => route('segments.academic.index', ['has_email' => 'no', 'has_phone' => 'no'])])
    </div>

    <x-flash-message />

    <x-segments.table
        rows-id="academic-rows"
        :records="$people"
        route-name="segments.academic.index"
        resource="{{ $resource }}"
        result-label="students"
        search-placeholder="Search students..."
        empty-message="No students match the current filters."
        :filters="$filters"
        :active-filters="collect()"
        print-title="Academic"
        print-description="Current students, alumni, former students, academic history, and completion status."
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
        bulk-email-url="{{ route('segments.academic.bulk-emails') }}"
        bulk-export-url="{{ route('segments.academic.bulk-export') }}"
        bulk-apply-tag-url="{{ route('segments.academic.bulk-apply-tag') }}"
        bulk-broadcast-url="{{ route('segments.academic.bulk-broadcast') }}"
        bulk-campaign-url="{{ route('segments.academic.bulk-campaign') }}"
        :campaign-enrollment-campaigns="$campaignEnrollmentCampaigns"
        :campaign-enrollment-callers="$campaignEnrollmentCallers"
        create-url="{{ route('people.create', ['profile' => 'academic']) }}"
        create-drawer-url="{{ route('people.drawer.create', ['profile' => 'academic']) }}"
        create-drawer-key="people.create.academic"
        :bulk-tag-options="$tagOptions"
        filter-drawer-url="{{ route('segments.academic.filters', request()->query()) }}"
        loading-label="students"
    >
        <x-slot name="filtersBar">
            <form method="GET" action="{{ route('segments.academic.index') }}" x-data="{ open: null, toggle(panel) { this.open = this.open === panel ? null : panel } }" @keydown.escape.window="open = null" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="search" value="{{ $filters['search'] }}">
                @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">

                <div class="relative" @click.outside="open === 'status' && (open = null)">
                    <button type="button" @click="toggle('status')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedStudentStatuses->isNotEmpty()])>Status{{ $studentStatusLabel ? ': '.$studentStatusLabel : '' }}</button>
                    <div x-show="open === 'status'" x-transition x-data='{ selectedStatuses: @json($selectedStudentStatuses->values()) }' class="crm-popover w-72 p-0" style="display: none;">
                        <div class="max-h-[26rem] overflow-y-auto p-3">
                            <div class="flex items-center justify-between gap-3"><span id="academic-status-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Student Status</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="selectedStatuses.length === 0" @click="selectedStatuses = []">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div>
                            <div role="group" aria-labelledby="academic-status-filter-label" class="mt-3 overflow-hidden rounded-xl border border-slate-200 bg-white">@foreach ($studentStatusOptions as $value => $label)<label data-value="{{ $value }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedStatuses.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="student_statuses[]" value="{{ $value }}" x-model="selectedStatuses" @checked($selectedStudentStatuses->contains($value)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $label }}</span></label>@endforeach</div>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'completion' && (open = null)">
                    <button type="button" @click="toggle('completion')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $completionStatusLabel || $filters['missing_completion'] === 'yes'])>Completion{{ $completionStatusLabel ? ': '.$completionStatusLabel : ($filters['missing_completion'] === 'yes' ? ': Missing' : '') }}</button>
                    <div x-show="open === 'completion'" x-transition x-data='{ completionStatus: @json($filters['completion_status']), missingCompletion: @json($filters['missing_completion']) }' class="crm-popover w-72 p-0" style="display: none;">
                        <div class="grid gap-3 p-3">
                            <div class="flex items-center justify-between gap-3"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Completion</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="completionStatus === '' && missingCompletion === ''" @click="completionStatus = ''; missingCompletion = ''">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div>
                            <select name="completion_status" x-model="completionStatus" class="crm-select-dense"><option value="">Any completion</option>@foreach ($completionStatusOptions as $status)<option value="{{ $status }}" @selected($filters['completion_status'] === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>@endforeach</select>
                            <select name="missing_completion" x-model="missingCompletion" class="crm-select-dense"><option value="">Include complete and missing</option><option value="yes" @selected($filters['missing_completion'] === 'yes')>Missing completion</option></select>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'academics' && (open = null)">
                    <button type="button" @click="toggle('academics')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['pbc_grad_year'] !== '' || $filters['major_studied'] !== ''])>Academic{{ $filters['pbc_grad_year'] !== '' ? ': PBC '.$filters['pbc_grad_year'] : ($filters['major_studied'] !== '' ? ': '.str($filters['major_studied'])->limit(24) : '') }}</button>
                    <div x-show="open === 'academics'" x-transition x-data='{ pbcGradYear: @json((string) $filters['pbc_grad_year']), majorStudied: @json($filters['major_studied']) }' class="crm-popover w-80 p-0" style="display: none;">
                        <div class="grid gap-3 p-3">
                            <div class="flex items-center justify-between gap-3"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Academic</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="pbcGradYear === '' && majorStudied === ''" @click="pbcGradYear = ''; majorStudied = ''">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div>
                            <select name="pbc_grad_year" x-model="pbcGradYear" class="crm-select-dense"><option value="">All PBC years</option>@foreach ($pbcGradYears as $year)<option value="{{ $year }}" @selected((string) $filters['pbc_grad_year'] === (string) $year)>{{ $year }}</option>@endforeach</select>
                            <select name="major_studied" x-model="majorStudied" class="crm-select-dense"><option value="">All majors</option>@foreach ($majorOptions as $major)<option value="{{ $major }}" @selected($filters['major_studied'] === $major)>{{ $major }}</option>@endforeach</select>
                        </div>
                    </div>
                </div>

                <div class="relative" @click.outside="open === 'church' && (open = null)">
                    <button type="button" @click="toggle('church')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $churchLabel])>Church{{ $churchLabel ? ': '.str($churchLabel)->limit(24) : '' }}</button>
                    <div x-show="open === 'church'" x-transition class="crm-popover w-[30rem] p-0" style="display: none;"><div class="grid gap-3 p-3"><div class="flex items-center justify-between gap-3"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Church</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700" @click="$el.closest('.crm-popover').querySelector('input[type=hidden][name=home_church_id]').value = ''; $el.closest('.crm-popover').querySelector('input[type=text]').value = ''">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><x-church-search-select name="home_church_id" label="Church" :selected="$filters['home_church_id']" empty-option="All churches" dense :show-label="false" /></div></div>
                </div>

                <div class="relative" @click.outside="open === 'contact' && (open = null)">
                    <button type="button" @click="toggle('contact')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $contactFilter !== ''])>@switch($contactFilter) @case('complete_contact') Contact: Complete @break @case('missing_both') Contact: Missing both @break @case('has_email') Contact: Has email @break @case('missing_email') Contact: Missing email @break @case('has_phone') Contact: Has phone @break @case('missing_phone') Contact: Missing phone @break @default Contact @endswitch</button>
                    <div x-show="open === 'contact'" x-transition x-data='{ hasEmail: @json($filters['has_email']), hasPhone: @json($filters['has_phone']) }' class="crm-popover w-72 p-0" style="display: none;"><div class="grid gap-3 p-3"><div class="flex items-center justify-between gap-3"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Contact</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="hasEmail === '' && hasPhone === ''" @click="hasEmail = ''; hasPhone = ''">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><label class="block"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Email</span><select name="has_email" x-model="hasEmail" class="crm-select-dense mt-1"><option value="">Any email status</option><option value="yes" @selected($filters['has_email'] === 'yes')>Has email</option><option value="no" @selected($filters['has_email'] === 'no')>Missing email</option></select></label><label class="block"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Phone</span><select name="has_phone" x-model="hasPhone" class="crm-select-dense mt-1"><option value="">Any phone status</option><option value="yes" @selected($filters['has_phone'] === 'yes')>Has phone</option><option value="no" @selected($filters['has_phone'] === 'no')>Missing phone</option></select></label></div></div>
                </div>

                <div class="relative" @click.outside="open === 'tags' && (open = null)">
                    <button type="button" @click="toggle('tags')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedTagNames->isNotEmpty()])>Tags{{ $tagLabel ? ': '.$tagLabel : '' }}</button>
                    <div x-show="open === 'tags'" x-transition x-data='{ selectedTags: @json(collect($filters['tag_ids'])->map(fn ($id) => (string) $id)->values()) }' class="crm-popover w-[28rem] p-0" style="display: none;"><div class="max-h-[26rem] overflow-y-auto p-3"><div class="flex items-center justify-between gap-3"><span id="academic-tags-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Tags</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:cursor-not-allowed disabled:text-slate-300" :disabled="selectedTags.length === 0" @click="selectedTags = []">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><div role="group" aria-labelledby="academic-tags-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">@forelse ($tagOptions as $tag)<label data-value="{{ $tag->id }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedTags.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" x-model="selectedTags" @checked(collect($filters['tag_ids'])->map(fn ($id) => (string) $id)->contains((string) $tag->id)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $tag->name }}</span></label>@empty<p class="px-3 py-2.5 text-sm text-slate-500">No tags available.</p>@endforelse</div></div></div>
                </div>

                @if ($activeFilters->isNotEmpty())
                    <a href="{{ route('segments.academic.index', ['per_page' => $perPage, 'columns' => $selectedColumns, 'sort' => $sort['column'], 'direction' => $sort['direction']]) }}" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 shadow-sm shadow-slate-950/5 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900"><x-lucide-x class="h-3.5 w-3.5 text-slate-400" />Clear</a>
                @endif
            </form>
        </x-slot>

        @foreach ($people as $person)
            @include('segments.academic._row', ['person' => $person])
        @endforeach
    </x-segments.table>
</x-segment-page>
