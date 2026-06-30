<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-3xl font-semibold text-white">Churches</h2>
                <p class="mt-2 text-sm text-slate-300">Manage partner churches and narrow down the exact church groups you need for outreach and reporting.</p>
            </div>
            <a href="{{ route('churches.create') }}" class="crm-button-primary">Add church</a>
        </div>
    </x-slot>

    <div class="crm-shell space-y-8">
        <section class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Filters</p>
                    <h3 class="mt-2 text-2xl font-semibold text-slate-950">Church directory</h3>
                    <p class="mt-2 text-sm text-slate-500">{{ $churches->total() }} {{ \Illuminate\Support\Str::plural('result', $churches->total()) }} found</p>
                </div>
                <a href="{{ route('churches.index') }}" class="text-sm font-semibold text-sky-700">Clear filters</a>
            </div>

            <form method="GET" action="{{ route('churches.index') }}" class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <x-input-label for="search" :value="'Search'" />
                    <input id="search" name="search" type="text" value="{{ $filters['search'] }}" class="crm-input" placeholder="Name, pastor, city, state, email, or phone">
                </div>
                <div>
                    <x-input-label for="state" :value="'State'" />
                    <select id="state" name="state" class="crm-select">
                        <option value="">All states</option>
                        @foreach ($states as $state)
                            <option value="{{ $state }}" @selected($filters['state'] === $state)>{{ $state }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="city" :value="'City'" />
                    <select id="city" name="city" class="crm-select">
                        <option value="">All cities</option>
                        @foreach ($cities as $city)
                            <option value="{{ $city }}" @selected($filters['city'] === $city)>{{ $city }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="has_christian_school" :value="'Christian School'" />
                    <select id="has_christian_school" name="has_christian_school" class="crm-select">
                        <option value="">All churches</option>
                        <option value="yes" @selected($filters['has_christian_school'] === 'yes')>Has Christian school</option>
                        <option value="no" @selected($filters['has_christian_school'] === 'no')>No Christian school</option>
                    </select>
                </div>
                <div>
                    <x-input-label for="has_pastor" :value="'Pastor'" />
                    <select id="has_pastor" name="has_pastor" class="crm-select">
                        <option value="">All churches</option>
                        <option value="yes" @selected($filters['has_pastor'] === 'yes')>Has pastor</option>
                        <option value="no" @selected($filters['has_pastor'] === 'no')>Missing pastor</option>
                    </select>
                </div>
                <div>
                    <x-input-label for="has_people" :value="'Linked People'" />
                    <select id="has_people" name="has_people" class="crm-select">
                        <option value="">All churches</option>
                        <option value="yes" @selected($filters['has_people'] === 'yes')>Has home church people</option>
                        <option value="no" @selected($filters['has_people'] === 'no')>No home church people</option>
                    </select>
                </div>
                <div class="flex items-end justify-end md:col-span-2 xl:col-span-4">
                    <button type="submit" class="crm-button-primary">Apply filters</button>
                </div>
            </form>

            @php
                $activeFilters = collect([
                    $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
                    $filters['state'] !== '' ? 'State: '.$filters['state'] : null,
                    $filters['city'] !== '' ? 'City: '.$filters['city'] : null,
                    $filters['has_christian_school'] === 'yes' ? 'Has Christian school' : null,
                    $filters['has_christian_school'] === 'no' ? 'No Christian school' : null,
                    $filters['has_pastor'] === 'yes' ? 'Has pastor' : null,
                    $filters['has_pastor'] === 'no' ? 'Missing pastor' : null,
                    $filters['has_people'] === 'yes' ? 'Has home church people' : null,
                    $filters['has_people'] === 'no' ? 'No home church people' : null,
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

        <div class="crm-panel p-6 sm:p-8">

            <div class="overflow-hidden rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Pastor</th>
                            <th class="px-4 py-3 font-semibold">Location</th>
                            <th class="px-4 py-3 font-semibold">Contact</th>
                            <th class="px-4 py-3 font-semibold">Christian School</th>
                            <th class="px-4 py-3 font-semibold">Home Church People</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($churches as $church)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950">{{ $church->display_name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $church->pastor ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ collect([$church->address_city, $church->address_state])->filter()->join(', ') ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $church->email ?: ($church->phone ?: 'N/A') }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $church->has_christian_school ? 'Yes' : 'No' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $church->home_people_count }}</td>
                                <td class="px-4 py-4 text-right"><a href="{{ route('churches.show', $church) }}" class="font-semibold text-sky-700">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-6 text-center text-slate-500">No churches match the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $churches->links() }}</div>
        </div>
    </div>
</x-app-layout>
