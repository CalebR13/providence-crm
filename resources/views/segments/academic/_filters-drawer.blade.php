@php
    $selectedStudentStatuses = collect($filters['student_statuses']);
@endphp

<template x-teleport="body">
<div>
<div class="fixed inset-0 z-40 bg-slate-950/30" onclick="document.getElementById('filter-drawer').replaceChildren()"></div>

<aside class="crm-drawer">
    <form method="GET" action="{{ route('segments.academic.index') }}" class="flex min-h-full flex-col">
        @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
        <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3"><div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Filters</p><h3 class="text-lg font-semibold text-slate-950">Student list</h3></div><button type="button" class="crm-drawer-icon-button" onclick="document.getElementById('filter-drawer').replaceChildren()" aria-label="Close filters" title="Close (Esc)"><x-lucide-x class="h-4 w-4" /></button></div>
        <div class="grid flex-1 gap-4 overflow-y-auto p-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, email, or phone"></div>
            <div class="sm:col-span-2">
                <x-input-label for="drawer_student_statuses" :value="'Student Status'" />
                <div id="drawer_student_statuses" role="group" aria-label="Student Status" class="mt-1 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                    @foreach ($studentStatusOptions as $value => $label)
                        <label @class([
                            'flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50',
                            'bg-sky-50 text-sky-900' => $selectedStudentStatuses->contains($value),
                            'text-slate-700' => ! $selectedStudentStatuses->contains($value),
                        ])>
                            <input type="checkbox" name="student_statuses[]" value="{{ $value }}" @checked($selectedStudentStatuses->contains($value)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div><x-input-label for="completion_status" :value="'Completion Status'" /><select id="completion_status" name="completion_status" class="crm-select-dense mt-1"><option value="">Any completion</option>@foreach ($completionStatusOptions as $status)<option value="{{ $status }}" @selected($filters['completion_status'] === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
            <div><x-input-label for="missing_completion" :value="'Completion Missing'" /><select id="missing_completion" name="missing_completion" class="crm-select-dense mt-1"><option value="">Include complete and missing</option><option value="yes" @selected($filters['missing_completion'] === 'yes')>Missing completion</option></select></div>
            <div><x-input-label for="pbc_grad_year" :value="'PBC Grad Year'" /><select id="pbc_grad_year" name="pbc_grad_year" class="crm-select-dense mt-1"><option value="">All PBC years</option>@foreach ($pbcGradYears as $year)<option value="{{ $year }}" @selected((string) $filters['pbc_grad_year'] === (string) $year)>{{ $year }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><x-input-label for="major_studied" :value="'Major Studied'" /><select id="major_studied" name="major_studied" class="crm-select-dense mt-1"><option value="">All majors</option>@foreach ($majorOptions as $major)<option value="{{ $major }}" @selected($filters['major_studied'] === $major)>{{ $major }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><x-church-search-select name="home_church_id" label="Church" :selected="$filters['home_church_id']" empty-option="All churches" dense /></div>
            <div><x-input-label for="gender" :value="'Gender'" /><select id="gender" name="gender" class="crm-select-dense mt-1"><option value="">Any gender</option>@foreach (App\Models\Person::GENDERS as $gender)<option value="{{ $gender }}" @selected($filters['gender'] === $gender)>{{ str($gender)->title() }}</option>@endforeach</select></div>
            <div><x-input-label for="age_min" :value="'Age min'" /><input id="age_min" type="number" min="0" max="120" name="age_min" value="{{ $filters['age_min'] }}" class="crm-input-dense mt-1" placeholder="Any"></div>
            <div><x-input-label for="age_max" :value="'Age max'" /><input id="age_max" type="number" min="0" max="120" name="age_max" value="{{ $filters['age_max'] }}" class="crm-input-dense mt-1" placeholder="Any"></div>
            <div><x-input-label for="has_email" :value="'Email'" /><select id="has_email" name="has_email" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_email'] === 'yes')>Has email</option><option value="no" @selected($filters['has_email'] === 'no')>Missing email</option></select></div>
            <div><x-input-label for="has_phone" :value="'Phone'" /><select id="has_phone" name="has_phone" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_phone'] === 'yes')>Has phone</option><option value="no" @selected($filters['has_phone'] === 'no')>Missing phone</option></select></div>
            <div class="sm:col-span-2"><x-multi-select-combobox mode="inline" name="tag_ids" label="Tags" :options="$tagOptions->map(fn ($tag) => ['value' => $tag->id, 'label' => $tag->name])->all()" :selected="$filters['tag_ids']" placeholder="All tags" /></div>
        </div>
        <div class="flex items-center justify-between border-t border-slate-200 p-4"><a href="{{ route('segments.academic.index', ['per_page' => $perPage, 'columns' => $selectedColumns]) }}" class="text-sm font-semibold text-slate-600">Clear filters</a><button class="crm-button-primary" type="submit">Apply filters</button></div>
    </form>
</aside>
</div>
</template>
