<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-3xl font-semibold text-white">People</h2>
                <p class="mt-2 text-sm text-slate-300">Track all contacts in one directory, then narrow down the exact group you need for follow-up and communication.</p>
            </div>
            <a href="{{ route('people.create') }}" class="crm-button-primary">Add person</a>
        </div>
    </x-slot>

    <div class="crm-shell space-y-8">
        <section class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Filters</p>
                    <h3 class="mt-2 text-2xl font-semibold text-slate-950">People directory</h3>
                    <p class="mt-2 text-sm text-slate-500">{{ $people->total() }} {{ \Illuminate\Support\Str::plural('result', $people->total()) }} found</p>
                </div>
                <a href="{{ route('people.index', ['per_page' => $perPage]) }}" class="text-sm font-semibold text-sky-700">Clear filters</a>
            </div>

            <form method="GET" action="{{ route('people.index') }}" class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <input type="hidden" name="per_page" value="{{ $perPage }}">
                <div>
                    <x-input-label for="search" :value="'Search'" />
                    <input id="search" name="search" type="text" value="{{ $filters['search'] }}" class="crm-input" placeholder="Name, email, or phone">
                </div>
                <div>
                    <x-input-label for="has_providence_profile" :value="'Providence Profile'" />
                    <select id="has_providence_profile" name="has_providence_profile" class="crm-select">
                        <option value="">All people</option>
                        <option value="yes" @selected($filters['has_providence_profile'] === 'yes')>Providence contacts</option>
                        <option value="no" @selected($filters['has_providence_profile'] === 'no')>Non-Providence contacts</option>
                    </select>
                </div>
                <div>
                    <x-input-label for="relationship_status" :value="'Providence status'" />
                    <select id="relationship_status" name="relationship_status" class="crm-select">
                        <option value="">All statuses</option>
                        @foreach ($relationshipStatuses as $status)
                            <option value="{{ $status }}" @selected($filters['relationship_status'] === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="interest_level" :value="'Interest Level'" />
                    <select id="interest_level" name="interest_level" class="crm-select">
                        <option value="">All interest levels</option>
                        @foreach ($interestLevels as $level)
                            <option value="{{ $level }}" @selected($filters['interest_level'] === $level)>{{ $level }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="ministry_role" :value="'Ministry role'" />
                    <select id="ministry_role" name="ministry_role" class="crm-select">
                        <option value="">All ministry roles</option>
                        @foreach ($ministryRoleOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['ministry_role'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="home_church_id" :value="'Home Church'" />
                    <select id="home_church_id" name="home_church_id" class="crm-select">
                        <option value="">All home churches</option>
                        @foreach ($churches as $church)
                            <option value="{{ $church->id }}" @selected($filters['home_church_id'] === (string) $church->id)>{{ $church->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="recruited_church_id" :value="'Recruited Church'" />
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
                    <x-input-label for="pbc_grad_year" :value="'PBC grad year'" />
                    <select id="pbc_grad_year" name="pbc_grad_year" class="crm-select">
                        <option value="">All years</option>
                        @foreach ($pbcGradYears as $year)
                            <option value="{{ $year }}" @selected($filters['pbc_grad_year'] === (string) $year)>{{ $year }}</option>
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
                    <x-input-label for="has_email" :value="'Email'" />
                    <select id="has_email" name="has_email" class="crm-select">
                        <option value="">All</option>
                        <option value="yes" @selected($filters['has_email'] === 'yes')>Has email</option>
                        <option value="no" @selected($filters['has_email'] === 'no')>Missing email</option>
                    </select>
                </div>
                <div>
                    <x-input-label for="has_phone" :value="'Phone'" />
                    <select id="has_phone" name="has_phone" class="crm-select">
                        <option value="">All</option>
                        <option value="yes" @selected($filters['has_phone'] === 'yes')>Has phone</option>
                        <option value="no" @selected($filters['has_phone'] === 'no')>Missing phone</option>
                    </select>
                </div>
                <div class="flex items-end justify-end md:col-span-2 xl:col-span-4">
                    <button type="submit" class="crm-button-primary">Apply filters</button>
                </div>
            </form>

            @php
                $activeFilters = collect([
                    $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
                    $filters['has_providence_profile'] === 'yes' ? 'Providence contacts' : null,
                    $filters['has_providence_profile'] === 'no' ? 'Non-Providence contacts' : null,
                    $filters['relationship_status'] !== '' ? 'Status: '.str($filters['relationship_status'])->replace('_', ' ')->title() : null,
                    $filters['interest_level'] !== '' ? 'Interest: '.$filters['interest_level'] : null,
                    $filters['ministry_role'] !== '' ? 'Ministry role: '.($ministryRoleOptions[$filters['ministry_role']] ?? $filters['ministry_role']) : null,
                    $filters['home_church_id'] !== '' ? 'Home Church: '.optional($churches->firstWhere('id', (int) $filters['home_church_id']))->display_name : null,
                    $filters['recruited_church_id'] !== '' ? 'Recruited Church: '.optional($churches->firstWhere('id', (int) $filters['recruited_church_id']))->display_name : null,
                    $filters['hs_grad_year'] !== '' ? 'HS Grad Year: '.$filters['hs_grad_year'] : null,
                    $filters['pbc_grad_year'] !== '' ? 'PBC Grad Year: '.$filters['pbc_grad_year'] : null,
                    $filters['origin'] !== '' ? 'Origin: '.str($filters['origin'])->replace('_', ' ')->title() : null,
                    $filters['has_email'] === 'yes' ? 'Has email' : null,
                    $filters['has_email'] === 'no' ? 'Missing email' : null,
                    $filters['has_phone'] === 'yes' ? 'Has phone' : null,
                    $filters['has_phone'] === 'no' ? 'Missing phone' : null,
                ])->filter()->values();
            @endphp

            @if ($activeFilters->isNotEmpty())
                <div class="mt-6 flex flex-wrap gap-2">
                    @foreach ($activeFilters as $filter)
                        <span class="rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700">{{ $filter }}</span>
                    @endforeach
                </div>
            @endif

        </section>

        <div x-data='infiniteTable("people-rows", @json($people->nextPageUrl()))' class="crm-panel p-4 sm:p-5">
            <div class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-slate-500">{{ $people->total() }} {{ \Illuminate\Support\Str::plural('person', $people->total()) }}. More rows load automatically as you scroll.</p>

                <form method="GET" action="{{ route('people.index') }}" class="flex items-center gap-2 text-sm text-slate-600">
                    @foreach ($filters as $key => $value)
                        @if ($value !== '')
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <label for="people_per_page" class="font-medium">Rows</label>
                    <select id="people_per_page" name="per_page" class="rounded-xl border-slate-300 py-2 pl-3 pr-8 text-sm focus:border-sky-500 focus:ring-sky-500" onchange="this.form.submit()">
                        @foreach ($perPageOptions as $option)
                            <option value="{{ $option }}" @selected($perPage === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                </form>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Tags</th>
                            <th class="px-4 py-3 font-semibold">Providence Status</th>
                            <th class="px-4 py-3 font-semibold">Home Church</th>
                            <th class="px-4 py-3 font-semibold">Recruited Church</th>
                            <th class="px-4 py-3 font-semibold">Interest</th>
                            <th class="px-4 py-3 font-semibold">Contact</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody id="people-rows" class="divide-y divide-slate-200 bg-white">
                        @forelse ($people as $person)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950">
                                    <div>{{ $person->full_name }}</div>
                                    @if ($person->ministry_role_label)
                                        <div class="mt-1 text-xs text-slate-500">{{ $person->ministry_role_label }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">
                                    <div class="flex flex-wrap gap-2">
                                        @if ($person->has_providence_profile)
                                            <span class="rounded-full bg-sky-100 px-2.5 py-1 text-xs font-semibold text-sky-800">Providence</span>
                                        @endif
                                        @foreach (collect($person->roles)->take(3) as $role)
                                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ $role }}</span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->has_providence_profile && $person->relationship_status !== 'never_attended' ? str($person->relationship_status)->replace('_', ' ')->title() : 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">
                                    @if ($person->homeChurch)
                                        <p>{{ $person->homeChurch->display_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ collect([$person->homeChurch->pastor ? 'Pastor '.$person->homeChurch->pastor : null, collect([$person->homeChurch->address_city, $person->homeChurch->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                                    @else
                                        Unassigned
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">
                                    @if ($person->recruitedChurch)
                                        <p>{{ $person->recruitedChurch->display_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ collect([$person->recruitedChurch->pastor ? 'Pastor '.$person->recruitedChurch->pastor : null, collect([$person->recruitedChurch->address_city, $person->recruitedChurch->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                                    @else
                                        Unassigned
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->interest_level ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">
                                    <p>{{ $person->email ?: 'No email' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $person->phone ?: 'No phone' }}</p>
                                </td>
                                <td class="px-4 py-4 text-right"><a href="{{ route('people.show', $person) }}" class="font-semibold text-sky-700">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-6 text-center text-slate-500">No people match the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div id="people-rows-pagination" data-next-url="{{ $people->nextPageUrl() }}"></div>

            <div x-ref="sentinel" class="h-8"></div>

            <div x-show="loading" class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-center text-sm font-medium text-slate-600" style="display: none;">Loading more people...</div>
            <div x-show="error" class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-center text-sm font-medium text-red-700" style="display: none;">
                Could not load more people.
                <button type="button" @click="loadMore()" class="ml-2 font-semibold underline">Retry</button>
            </div>

            <noscript>
                <div class="mt-6">{{ $people->links() }}</div>
            </noscript>
        </div>
    </div>
</x-app-layout>
