@php
    $selectedMajors = collect($filters['majors'])->push($filters['major'])->filter()->unique()->values();
@endphp

<div class="fixed inset-0 z-40 bg-slate-950/30" onclick="document.getElementById('filter-drawer').replaceChildren()"></div>

<aside class="crm-drawer">
    <form method="GET" action="{{ route('recruiting.index') }}" class="flex min-h-full flex-col">
        @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
        <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3"><div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Filters</p><h3 class="text-lg font-semibold text-slate-950">Prospect list</h3></div><button type="button" class="crm-toolbar-button" onclick="document.getElementById('filter-drawer').replaceChildren()">Esc</button></div>
        <div class="grid flex-1 gap-4 overflow-y-auto p-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, email, or phone"></div>
            <div><x-input-label for="interest_level" :value="'Interest Level'" /><select id="interest_level" name="interest_level" class="crm-select-dense mt-1"><option value="">All interest levels</option>@foreach (App\Models\Person::INTEREST_LEVELS as $level)<option value="{{ $level }}" @selected($filters['interest_level'] === $level)>{{ $level }}</option>@endforeach</select></div>
            <div>
                <x-church-search-select name="recruited_church_id" label="Recruited church" :selected="$filters['recruited_church_id']" empty-option="All recruited churches" dense />
            </div>
            <div><x-input-label for="hs_grad_year" :value="'HS grad year'" /><select id="hs_grad_year" name="hs_grad_year" class="crm-select-dense mt-1"><option value="">All years</option>@foreach ($hsGradYears as $year)<option value="{{ $year }}" @selected($filters['hs_grad_year'] === (string) $year)>{{ $year }}</option>@endforeach</select></div>
            <div><x-input-label for="gender" :value="'Gender'" /><select id="gender" name="gender" class="crm-select-dense mt-1"><option value="">All genders</option>@foreach (App\Models\Person::GENDERS as $gender)<option value="{{ $gender }}" @selected($filters['gender'] === $gender)>{{ str($gender)->title() }}</option>@endforeach</select></div>
            <div><x-input-label for="grade_min" :value="'Grade from'" /><select id="grade_min" name="grade_min" class="crm-select-dense mt-1"><option value="">Any</option>@foreach (range(1, 12) as $grade)<option value="{{ $grade }}" @selected($filters['grade_min'] === (string) $grade)>{{ $grade }}</option>@endforeach</select></div>
            <div><x-input-label for="grade_max" :value="'Grade to'" /><select id="grade_max" name="grade_max" class="crm-select-dense mt-1"><option value="">Any</option>@foreach (range(1, 12) as $grade)<option value="{{ $grade }}" @selected($filters['grade_max'] === (string) $grade)>{{ $grade }}</option>@endforeach</select></div>
            <div><x-input-label for="age_min" :value="'Age min'" /><input id="age_min" type="number" min="0" max="120" name="age_min" value="{{ $filters['age_min'] }}" class="crm-input-dense mt-1" placeholder="Any"></div>
            <div><x-input-label for="age_max" :value="'Age max'" /><input id="age_max" type="number" min="0" max="120" name="age_max" value="{{ $filters['age_max'] }}" class="crm-input-dense mt-1" placeholder="Any"></div>
            <div><x-input-label for="origin" :value="'Origin'" /><select id="origin" name="origin" class="crm-select-dense mt-1"><option value="">All origins</option>@foreach ($origins as $origin)<option value="{{ $origin }}" @selected($filters['origin'] === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
            <div><x-input-label for="has_email" :value="'Email'" /><select id="has_email" name="has_email" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_email'] === 'yes')>Has email</option><option value="no" @selected($filters['has_email'] === 'no')>Missing email</option></select></div>
            <div><x-input-label for="has_phone" :value="'Phone'" /><select id="has_phone" name="has_phone" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_phone'] === 'yes')>Has phone</option><option value="no" @selected($filters['has_phone'] === 'no')>Missing phone</option></select></div>
            <div class="sm:col-span-2"><x-multi-select-combobox name="majors" label="Majors of interest" :options="$majors" :selected="$selectedMajors" placeholder="All majors" /></div>
            <div class="sm:col-span-2"><x-multi-select-combobox name="tag_ids" label="Tags" :options="$tagOptions->map(fn ($tag) => ['value' => $tag->id, 'label' => $tag->name])->all()" :selected="$filters['tag_ids']" placeholder="All tags" /></div>
        </div>
        <div class="flex items-center justify-between border-t border-slate-200 p-4"><a href="{{ route('recruiting.index', ['per_page' => $perPage, 'columns' => $selectedColumns]) }}" class="text-sm font-semibold text-slate-600">Clear filters</a><button class="crm-button-primary" type="submit">Apply filters</button></div>
    </form>
</aside>
