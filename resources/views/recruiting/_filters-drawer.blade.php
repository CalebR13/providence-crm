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
                <x-input-label for="recruited_church_id_search" :value="'Recruited church'" />
                <div class="mt-1" x-data="churchFilterSelect({ name: 'recruited_church_id', searchUrl: @js($churchSearchUrl), selectedId: @js($filters['recruited_church_id']), selectedLabel: @js(optional($selectedChurches->get((int) $filters['recruited_church_id']))->display_name), emptyLabel: 'All recruited churches' })">
                    <input type="hidden" :name="name" x-model="selectedId">
                    <div class="relative" @click.outside="open = false">
                        <input id="recruited_church_id_search" x-model="query" @focus="open = true; fetchOptions()" @input.debounce.180ms="selectedId = ''; selectedLabel = ''; open = true; fetchOptions()" class="crm-input-dense" placeholder="Search churches..." autocomplete="off">
                        <div x-show="open" x-transition class="absolute z-30 mt-2 max-h-72 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl shadow-slate-950/10" style="display: none;">
                            <button type="button" @click="clearSelection()" class="block w-full border-b border-slate-100 px-3 py-2 text-left text-sm font-medium text-slate-700 hover:bg-slate-50" x-text="emptyLabel"></button>
                            <template x-for="church in options" :key="church.id">
                                <button type="button" @click="selectChurch(church)" class="block w-full px-3 py-2 text-left hover:bg-sky-50">
                                    <span class="block text-sm font-medium text-slate-800" x-text="church.name"></span>
                                    <span class="mt-0.5 block text-xs text-slate-500" x-text="church.subtitle"></span>
                                </button>
                            </template>
                            <p x-show="!loading && options.length === 0" class="px-3 py-2 text-sm text-slate-500">No churches match this search.</p>
                            <p x-show="loading" class="px-3 py-2 text-sm text-slate-500">Searching...</p>
                        </div>
                    </div>
                </div>
            </div>
            <div><x-input-label for="hs_grad_year" :value="'HS grad year'" /><select id="hs_grad_year" name="hs_grad_year" class="crm-select-dense mt-1"><option value="">All years</option>@foreach ($hsGradYears as $year)<option value="{{ $year }}" @selected($filters['hs_grad_year'] === (string) $year)>{{ $year }}</option>@endforeach</select></div>
            <div><x-input-label for="origin" :value="'Origin'" /><select id="origin" name="origin" class="crm-select-dense mt-1"><option value="">All origins</option>@foreach ($origins as $origin)<option value="{{ $origin }}" @selected($filters['origin'] === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><x-input-label for="major" :value="'Major of interest'" /><select id="major" name="major" class="crm-select-dense mt-1"><option value="">All majors</option>@foreach ($majors as $major)<option value="{{ $major }}" @selected($filters['major'] === $major)>{{ $major }}</option>@endforeach</select></div>
        </div>
        <div class="flex items-center justify-between border-t border-slate-200 p-4"><a href="{{ route('recruiting.index', ['per_page' => $perPage, 'columns' => $selectedColumns]) }}" class="text-sm font-semibold text-slate-600">Clear filters</a><button class="crm-button-primary" type="submit">Apply filters</button></div>
    </form>
</aside>
