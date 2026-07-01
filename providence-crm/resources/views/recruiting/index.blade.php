<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-sm uppercase tracking-[0.3em] text-sky-200/80">Recruiting Central</p>
                <h2 class="mt-2 text-3xl font-semibold text-white">Prospect pipeline workspace</h2>
                <p class="mt-2 max-w-3xl text-sm text-slate-300">Focused recruiting workspace for prospects with active PBC lead status. Ministry contacts and non-recruiting records stay in the full People directory.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('people.create') }}" class="crm-button-primary">Add person</a>
                <a href="{{ route('people.index') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">View full directory</a>
            </div>
        </div>
    </x-slot>

    <div class="crm-shell space-y-8">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="crm-panel p-6">
                <p class="crm-muted">Recruiting People</p>
                <p class="mt-3 text-4xl font-semibold text-slate-950">{{ $stats['recruiting_people'] }}</p>
            </div>
            <div class="crm-panel p-6">
                <p class="crm-muted">Missing Contact Info</p>
                <p class="mt-3 text-4xl font-semibold text-slate-950">{{ $stats['missing_contact'] }}</p>
            </div>
        </div>

        <section x-data='infiniteTable("recruiting-rows", @json($people->nextPageUrl()))' class="crm-panel p-6 sm:p-8">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Pipeline</p>
                    <h3 class="mt-2 text-2xl font-semibold text-slate-950">Interest levels</h3>
                </div>
            </div>

            <div class="mt-6 grid gap-4 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-8">
                @foreach ($pipeline as $level)
                    <a href="{{ route('recruiting.index', array_filter(array_merge(request()->query(), ['interest_level' => $level['level']]))) }}" class="rounded-3xl bg-slate-950 px-5 py-6 text-white shadow-lg shadow-slate-950/10 transition hover:-translate-y-0.5">
                        <p class="text-sm text-slate-300">{{ $level['level'] }}</p>
                        <p class="mt-3 text-4xl font-semibold">{{ $level['count'] }}</p>
                    </a>
                @endforeach
            </div>
        </section>

        <section class="crm-panel p-6 sm:p-8">
            <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Filters</p>
                    <h3 class="mt-2 text-2xl font-semibold text-slate-950">Prospect list</h3>
                </div>
                <a href="{{ route('recruiting.index', ['per_page' => $perPage]) }}" class="text-sm font-semibold text-sky-700">Clear filters</a>
            </div>

            <form method="GET" action="{{ route('recruiting.index') }}" class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <input type="hidden" name="per_page" value="{{ $perPage }}">
                <div>
                    <x-input-label for="search" :value="'Search'" />
                    <input id="search" name="search" type="text" value="{{ $filters['search'] }}" class="crm-input" placeholder="Name, email, or phone">
                </div>
                <div>
                    <x-input-label for="interest_level" :value="'Interest Level'" />
                    <select id="interest_level" name="interest_level" class="crm-select">
                        <option value="">All interest levels</option>
                        @foreach (App\Models\Person::INTEREST_LEVELS as $level)
                            <option value="{{ $level }}" @selected($filters['interest_level'] === $level)>{{ $level }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="recruited_church_id" :value="'Recruited church'" />
                    <select id="recruited_church_id" name="recruited_church_id" class="crm-select">
                        <option value="">All recruited churches</option>
                        @foreach ($churches as $church)
                            <option value="{{ $church->id }}" @selected($filters['recruited_church_id'] === (string) $church->id)>{{ $church->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="hs_grad_year" :value="'HS grad year'" />
                    <select id="hs_grad_year" name="hs_grad_year" class="crm-select">
                        <option value="">All years</option>
                        @foreach ($hsGradYears as $year)
                            <option value="{{ $year }}" @selected($filters['hs_grad_year'] === (string) $year)>{{ $year }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="origin" :value="'Origin'" />
                    <select id="origin" name="origin" class="crm-select">
                        <option value="">All origins</option>
                        @foreach ($origins as $origin)
                            <option value="{{ $origin }}" @selected($filters['origin'] === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="major" :value="'Major of interest'" />
                    <select id="major" name="major" class="crm-select">
                        <option value="">All majors</option>
                        @foreach ($majors as $major)
                            <option value="{{ $major }}" @selected($filters['major'] === $major)>{{ $major }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2 xl:col-span-4 flex justify-end">
                    <button type="submit" class="crm-button-primary">Apply filters</button>
                </div>
            </form>

            <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-slate-500">{{ $people->total() }} {{ \Illuminate\Support\Str::plural('prospect', $people->total()) }}. More rows load automatically as you scroll.</p>

                <form method="GET" action="{{ route('recruiting.index') }}" class="flex items-center gap-2 text-sm text-slate-600">
                    @foreach ($filters as $key => $value)
                        @if ($value !== '')
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <label for="recruiting_per_page" class="font-medium">Rows</label>
                    <select id="recruiting_per_page" name="per_page" class="rounded-xl border-slate-300 py-2 pl-3 pr-8 text-sm focus:border-sky-500 focus:ring-sky-500" onchange="this.form.submit()">
                        @foreach ($perPageOptions as $option)
                            <option value="{{ $option }}" @selected($perPage === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                </form>
            </div>

            <div class="mt-3 overflow-x-auto rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Stage</th>
                            <th class="px-4 py-3 font-semibold">Recruited Church</th>
                            <th class="px-4 py-3 font-semibold">HS Grad Year</th>
                            <th class="px-4 py-3 font-semibold">Origin</th>
                            <th class="px-4 py-3 font-semibold">Majors</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody id="recruiting-rows" class="divide-y divide-slate-200 bg-white">
                        @forelse ($people as $person)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950">{{ $person->full_name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->interest_level ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">
                                    @if ($person->recruitedChurch)
                                        <p>{{ $person->recruitedChurch->display_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ collect([$person->recruitedChurch->pastor ? 'Pastor '.$person->recruitedChurch->pastor : null, collect([$person->recruitedChurch->address_city, $person->recruitedChurch->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                                    @else
                                        Unassigned
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->hs_grad_year ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->origin ? str($person->origin)->replace('_', ' ')->title() : 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ collect($person->majors_of_interest)->join(', ') ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-right"><a href="{{ route('people.show', $person) }}" class="font-semibold text-sky-700">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-6 text-center text-slate-500">No recruiting prospects match the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div id="recruiting-rows-pagination" data-next-url="{{ $people->nextPageUrl() }}"></div>

            <div x-ref="sentinel" class="h-8"></div>

            <div x-show="loading" class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-center text-sm font-medium text-slate-600" style="display: none;">Loading more prospects...</div>
            <div x-show="error" class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-center text-sm font-medium text-red-700" style="display: none;">
                Could not load more prospects.
                <button type="button" @click="loadMore()" class="ml-2 font-semibold underline">Retry</button>
            </div>

            <noscript>
                <div class="mt-6">{{ $people->links() }}</div>
            </noscript>
        </section>
    </div>
</x-app-layout>
