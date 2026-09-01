@php
    $selectedMajors = collect($filters['majors'])->push($filters['major'])->filter()->unique()->values();
    $selectedStages = collect($filters['interest_levels']);
    $stageFilterOptions = collect(App\Models\Person::INTEREST_LEVELS)
        ->map(fn ($stage) => ['value' => $stage, 'label' => $stage])
        ->push(['value' => $missingStageFilterValue, 'label' => 'No stage'])
        ->values();
    $selectedGradYears = collect($filters['hs_grad_years'])->sortDesc()->values();
    $selectedGradYearGroups = collect($filters['hs_grad_year_groups']);
    $selectedOrigins = collect($filters['origins']);
    $selectedRecruiterValues = collect($filters['recruiter_ids'])->map(fn ($id) => (string) $id)->values();
    $recruiterFilterOptions = collect([['value' => $unassignedRecruiterFilterValue, 'label' => 'Unassigned']])
        ->merge($recruiterOptions->map(fn ($recruiter) => ['value' => (string) $recruiter->id, 'label' => $recruiter->name]))
        ->values();
    $communicationStatusLabels = [
        'has' => 'Has comms',
        'never' => 'Never contacted',
        'stale_14' => 'No comms 14+ days',
        'stale_30' => 'No comms 30+ days',
    ];
@endphp

<template x-teleport="body">
<div>
<div class="fixed inset-0 z-40 bg-slate-950/30" onclick="document.getElementById('filter-drawer').replaceChildren()"></div>

<aside class="crm-drawer">
    <form method="GET" action="{{ route('recruiting.index') }}" class="flex min-h-full flex-col">
        @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
        <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3"><div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Filters</p><h3 class="text-lg font-semibold text-slate-950">Prospect list</h3></div><button type="button" class="crm-drawer-icon-button" onclick="document.getElementById('filter-drawer').replaceChildren()" aria-label="Close filters" title="Close (Esc)"><x-lucide-x class="h-4 w-4" /></button></div>
        <div class="grid flex-1 gap-4 overflow-y-auto p-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, email, or phone"></div>
            <div class="sm:col-span-2"><x-multi-select-combobox mode="inline" name="interest_levels" label="Interest Level" :options="$stageFilterOptions" :selected="$selectedStages" placeholder="All interest levels" /></div>
            <div class="sm:col-span-2">
                <x-input-label for="drawer_origins" :value="'Origin'" />
                <div id="drawer_origins" role="group" aria-label="Origin" class="mt-1 overflow-hidden rounded-xl border border-slate-200 bg-white">
                    @foreach ($origins as $origin)
                        <label @class([
                            'flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50',
                            'bg-sky-50 text-sky-900' => $selectedOrigins->contains($origin),
                            'text-slate-700' => ! $selectedOrigins->contains($origin),
                        ])>
                            <input type="checkbox" name="origins[]" value="{{ $origin }}" @checked($selectedOrigins->contains($origin)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                            <span>{{ str($origin)->replace('_', ' ')->title() }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="sm:col-span-2">
                <div
                    hx-get="{{ route('recruiting.church-options', request()->query()) }}"
                    hx-trigger="load once"
                    hx-swap="innerHTML"
                >
                    <input type="hidden" name="church_status" value="{{ $filters['church_status'] }}">
                    @foreach ($filters['home_church_ids'] as $churchId)
                        <input type="hidden" name="home_church_ids[]" value="{{ $churchId }}">
                    @endforeach
                    <x-input-label for="drawer_churches_loading" :value="'Church'" />
                    <p id="drawer_churches_loading" class="mt-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-500">Loading churches with active recruits...</p>
                </div>
            </div>
            <div class="sm:col-span-2">
                <x-input-label for="drawer_recruiters" :value="'Recruiter'" />
                <div id="drawer_recruiters" role="group" aria-label="Recruiter" class="mt-1 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                    @foreach ($recruiterFilterOptions as $recruiterOption)
                        <label @class([
                            'flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50',
                            'bg-sky-50 text-sky-900' => $selectedRecruiterValues->contains($recruiterOption['value']),
                            'text-slate-700' => ! $selectedRecruiterValues->contains($recruiterOption['value']),
                        ])>
                            <input type="checkbox" name="recruiter_ids[]" value="{{ $recruiterOption['value'] }}" @checked($selectedRecruiterValues->contains($recruiterOption['value'])) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                            <span class="truncate">{{ $recruiterOption['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="sm:col-span-2">
                <x-input-label for="drawer_grade_years" :value="'Grade'" />
                <div id="drawer_grade_years" role="group" aria-label="Grade" class="mt-1 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                    @forelse ($hsGradYears as $year)
                        @php($gradeHint = $gradYearGradeHints[(int) $year] ?? null)
                        <label @class([
                            'flex cursor-pointer items-center justify-between gap-3 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50',
                            'bg-sky-50 text-sky-900' => $selectedGradYears->contains((int) $year),
                            'text-slate-700' => ! $selectedGradYears->contains((int) $year),
                        ])>
                            <span class="flex min-w-0 items-center gap-2">
                                <input type="checkbox" name="hs_grad_years[]" value="{{ $year }}" @checked($selectedGradYears->contains((int) $year)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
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
                        <label @class([
                            'flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50',
                            'bg-sky-50 text-sky-900' => $selectedGradYearGroups->contains($group),
                            'text-slate-700' => ! $selectedGradYearGroups->contains($group),
                        ])>
                            <input type="checkbox" name="hs_grad_year_groups[]" value="{{ $group }}" @checked($selectedGradYearGroups->contains($group)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div><x-input-label for="gender" :value="'Gender'" /><select id="gender" name="gender" class="crm-select-dense mt-1"><option value="">All genders</option>@foreach (App\Models\Person::GENDERS as $gender)<option value="{{ $gender }}" @selected($filters['gender'] === $gender)>{{ str($gender)->title() }}</option>@endforeach</select></div>
            <div><x-input-label for="age_min" :value="'Age min'" /><input id="age_min" type="number" min="0" max="120" name="age_min" value="{{ $filters['age_min'] }}" class="crm-input-dense mt-1" placeholder="Any"></div>
            <div><x-input-label for="age_max" :value="'Age max'" /><input id="age_max" type="number" min="0" max="120" name="age_max" value="{{ $filters['age_max'] }}" class="crm-input-dense mt-1" placeholder="Any"></div>
            <div><x-input-label for="has_email" :value="'Email'" /><select id="has_email" name="has_email" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_email'] === 'yes')>Has email</option><option value="no" @selected($filters['has_email'] === 'no')>Missing email</option></select></div>
            <div><x-input-label for="has_phone" :value="'Phone'" /><select id="has_phone" name="has_phone" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_phone'] === 'yes')>Has phone</option><option value="no" @selected($filters['has_phone'] === 'no')>Missing phone</option></select></div>
            <div class="sm:col-span-2"><x-input-label for="communication_status" :value="'Communication activity'" /><select id="communication_status" name="communication_status" class="crm-select-dense mt-1"><option value="">Any communication</option>@foreach ($communicationStatusLabels as $value => $label)<option value="{{ $value }}" @selected($filters['communication_status'] === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><x-multi-select-combobox mode="inline" name="majors" label="Majors of interest" :options="$majors" :selected="$selectedMajors" placeholder="All majors" /></div>
            <div class="sm:col-span-2"><x-multi-select-combobox mode="inline" name="tag_ids" label="Recruiting Tags" :options="$tagOptions->map(fn ($tag) => ['value' => $tag->id, 'label' => $tag->name])->all()" :selected="$filters['tag_ids']" placeholder="All recruiting tags" /></div>
        </div>
        <div class="flex items-center justify-between border-t border-slate-200 p-4"><a href="{{ route('recruiting.index', ['per_page' => $perPage, 'columns' => $selectedColumns]) }}" class="text-sm font-semibold text-slate-600">Clear filters</a><button class="crm-button-primary" type="submit">Apply filters</button></div>
    </form>
</aside>
</div>
</template>
