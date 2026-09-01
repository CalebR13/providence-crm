<template x-teleport="body">
<div>
<div class="fixed inset-0 z-40 bg-slate-950/30" onclick="document.getElementById('filter-drawer').replaceChildren()"></div>

<aside class="crm-drawer">
    <form method="GET" action="{{ route('segments.ministry.index') }}" class="flex min-h-full flex-col">
        @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
        <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3"><div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Filters</p><h3 class="text-lg font-semibold text-slate-950">Ministry list</h3></div><button type="button" class="crm-drawer-icon-button" onclick="document.getElementById('filter-drawer').replaceChildren()" aria-label="Close filters" title="Close (Esc)"><x-lucide-x class="h-4 w-4" /></button></div>
        <div class="grid flex-1 gap-4 overflow-y-auto p-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, email, or phone"></div>
            <div><x-input-label for="ministry_role" :value="'Ministry Role'" /><select id="ministry_role" name="ministry_role" class="crm-select-dense mt-1"><option value="">All ministry roles</option>@foreach ($ministryRoleOptions as $value => $label)<option value="{{ $value }}" @selected($filters['ministry_role'] === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="sm:col-span-2">
                <div
                    hx-get="{{ route('segments.ministry.church-options', request()->query()) }}"
                    hx-trigger="load once"
                    hx-swap="innerHTML"
                >
                    <input type="hidden" name="church_status" value="{{ $filters['church_status'] }}">
                    @foreach ($filters['home_church_ids'] as $churchId)
                        <input type="hidden" name="home_church_ids[]" value="{{ $churchId }}">
                    @endforeach
                    <x-input-label for="drawer_churches_loading" :value="'Church'" />
                    <p id="drawer_churches_loading" class="mt-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-500">Loading churches with ministry people...</p>
                </div>
            </div>
            <fieldset>
                <legend class="text-sm font-medium text-slate-700">Church State</legend>
                <div class="mt-1 max-h-48 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                    @forelse ($states as $state)
                        <label class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-sky-50">
                            <input type="checkbox" name="states[]" value="{{ $state }}" @checked(collect($filters['states'])->contains($state)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                            <span>{{ $state }}</span>
                        </label>
                    @empty
                        <p class="px-3 py-2.5 text-sm text-slate-500">No church states available.</p>
                    @endforelse
                </div>
            </fieldset>
            <div><x-input-label for="missing_contact" :value="'Contact'" /><select id="missing_contact" name="missing_contact" class="crm-select-dense mt-1"><option value="">All ministry people</option><option value="yes" @selected($filters['missing_contact'] === 'yes')>Missing email and phone</option></select></div>
        </div>
        <div class="flex items-center justify-between border-t border-slate-200 p-4"><a href="{{ route('segments.ministry.index', ['per_page' => $perPage, 'columns' => $selectedColumns]) }}" class="text-sm font-semibold text-slate-600">Clear filters</a><button class="crm-button-primary" type="submit">Apply filters</button></div>
    </form>
</aside>
</div>
</template>
