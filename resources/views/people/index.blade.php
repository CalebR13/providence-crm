<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-white">People</h2>
                <p class="mt-1 text-xs text-slate-300">Dense contact directory for filtering, scanning, and follow-up.</p>
            </div>
            <x-new-record-button :href="route('people.create')" />
        </div>
    </x-slot>

    @php
        $selectedTags = $tagOptions->whereIn('id', collect($filters['tag_ids'])->map(fn ($id) => (int) $id));
        $selectedProfiles = collect($filters['profiles'])
            ->map(fn ($profile) => $profileOptions[$profile]['label'] ?? null)
            ->filter();
        $selectedHomeChurches = collect($filters['home_church_ids'])
            ->map(fn ($id) => optional($selectedChurches->get((int) $id))->display_name)
            ->filter();
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $selectedTags->isNotEmpty() ? 'Tags: '.$selectedTags->pluck('name')->join(', ') : null,
            $selectedProfiles->isNotEmpty() ? 'Profile: '.$selectedProfiles->join(', ') : null,
            $selectedHomeChurches->isNotEmpty() ? 'Church: '.$selectedHomeChurches->join(', ') : null,
            $filters['states'] !== [] ? 'State: '.collect($filters['states'])->join(', ') : null,
            $filters['origin'] !== '' ? 'Origin: '.str($filters['origin'])->replace('_', ' ')->title() : null,
            $filters['has_email'] === 'yes' ? 'Has email' : null,
            $filters['has_email'] === 'no' ? 'Missing email' : null,
            $filters['has_phone'] === 'yes' ? 'Has phone' : null,
            $filters['has_phone'] === 'no' ? 'Missing phone' : null,
        ])->filter()->values();
    @endphp

    <div class="crm-shell crm-table-shell">
        <x-flash-message />

        <x-power-table
            rows-id="people-rows"
            resource="people"
            route-name="people.index"
            :paginator="$people"
            result-label="people"
            all-label="All people"
            search-placeholder="Search people..."
            :filters="$filters"
            :active-filters="$activeFilters"
            :available-columns="$availableColumns"
            :selected-columns="$selectedColumns"
            :export-columns="$exportColumns"
            :sortable-columns="$sortableColumns"
            :sort="$sort"
            :per-page="$perPage"
            :per-page-options="$perPageOptions"
            :per-page-cookie-name="$perPageCookieName"
            :preference-cookie-scope="$preferenceCookieScope"
            :density="$density"
            :density-cookie-name="$densityCookieName"
            :saved-views="$savedViews"
            :current-view="$currentView"
            :system-views="$systemViews"
            :create-url="route('people.create')"
            :create-drawer-url="route('people.drawer.create')"
            create-drawer-key="people.create"
            :bulk-email-url="route('people.bulk-emails')"
            :bulk-export-url="route('people.bulk-export')"
            :bulk-apply-tag-url="route('people.bulk-apply-tag')"
            :bulk-tag-options="$tagOptions"
            filter-heading="People directory"
            selectable
        >
            @foreach ($people as $person)
                @php
                    $profileSummaries = $person->profileSummaries();
                    $primaryProfileSummary = $profileSummaries[0] ?? null;
                    $primaryProfileLabel = $primaryProfileSummary
                        ? trim($primaryProfileSummary['label'].(! empty($primaryProfileSummary['detail']) ? ': '.$primaryProfileSummary['detail'] : ''))
                        : 'Person';
                @endphp
                <tr class="hover:bg-sky-50/40" data-row-id="{{ $person->id }}" data-email="{{ $person->email }}" data-name="{{ $person->full_name }}" data-primary="{{ $primaryProfileLabel }}" data-secondary="{{ $person->homeChurch?->display_name }}" data-phone="{{ $person->formatted_phone }}" data-url="{{ route('people.show', $person) }}">
                    <td><input type="checkbox" value="{{ $person->id }}" :checked="isRowSelected('{{ $person->id }}')" @click="toggleRow('{{ $person->id }}', $event.target.checked, $event)" class="row-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></td>
                    @foreach ($selectedColumns as $key)
                        @switch($key)
                            @case('name')
                                <td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', $person) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="hover:text-sky-700">{{ $person->full_name }}</a></td>
                                @break
                            @case('profiles')
                                <td class="min-w-64">
                                    <div class="flex flex-wrap gap-1.5">
                                        @forelse ($profileSummaries as $summary)
                                            <span @class([
                                                'inline-flex max-w-full items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1',
                                                'bg-cyan-50 text-cyan-800 ring-cyan-200' => $summary['tone'] === 'recruiting',
                                                'bg-emerald-50 text-emerald-800 ring-emerald-200' => $summary['tone'] === 'ministry',
                                                'bg-violet-50 text-violet-800 ring-violet-200' => $summary['tone'] === 'academic',
                                                'bg-amber-50 text-amber-800 ring-amber-200' => $summary['tone'] === 'speaker',
                                                'bg-slate-100 text-slate-700 ring-slate-200' => ! in_array($summary['tone'], ['recruiting', 'ministry', 'academic', 'speaker'], true),
                                            ]) title="{{ $summary['detail'] ? $summary['label'].': '.$summary['detail'] : $summary['label'] }}">
                                                <span>{{ $summary['label'] }}</span>
                                                @if ($summary['detail'])
                                                    <span class="font-medium opacity-80">{{ $summary['detail'] }}</span>
                                                @endif
                                            </span>
                                        @empty
                                            <span class="text-sm text-slate-400">Contact</span>
                                        @endforelse
                                    </div>
                                </td>
                                @break
                            @case('tags')
                                <td>
                                    <div class="flex gap-1">
                                        @forelse ($person->tags->take(3) as $tag)
                                            <span class="rounded bg-sky-100 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700">{{ $tag->name }}</span>
                                        @empty
                                            @foreach (collect($person->roles)->take(2) as $role)
                                                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold text-slate-700">{{ $role }}</span>
                                            @endforeach
                                        @endforelse
                                    </div>
                                </td>
                                @break
                            @case('ministry_role')<td>{{ $person->ministry_role_label ?: 'N/A' }}</td>@break
                            @case('home_church')
                                <td title="{{ $person->homeChurch?->display_name }}">
                                    @if ($person->homeChurch)
                                        <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="font-medium text-slate-700 hover:text-sky-700">{{ str($person->homeChurch->shortened_name)->limit(36) }}</a>
                                    @else
                                        Unassigned
                                    @endif
                                </td>
                                @break
                            @case('email')<td>{{ $person->email ?: 'No email' }}</td>@break
                            @case('phone')<td>{{ $person->formatted_phone ?: 'No phone' }}</td>@break
                            @case('hs_grad_year')<td>{{ $person->effectiveHsGradYear() ?: 'N/A' }}</td>@break
                            @case('pbc_grad_year')<td>{{ $person->effectivePbcGradYear() ?: 'N/A' }}</td>@break
                            @case('origin')<td>{{ $person->effectiveOrigin() ? str($person->effectiveOrigin())->replace('_', ' ')->title() : 'N/A' }}</td>@break
                            @case('updated_at')<td>{{ $person->updated_at?->format('M j, Y') }}</td>@break
                        @endswitch
                    @endforeach
                </tr>
            @endforeach

            <x-slot name="empty">No people match the current filters.</x-slot>

            <x-slot name="filtersDrawer">
                @php
                    $tagFilterOptions = $tagOptions->map(fn ($tag) => ['value' => (string) $tag->id, 'label' => $tag->name])->values();
                    $profileFilterOptions = collect($profileOptions)->map(fn ($profile, $key) => ['value' => $key, 'label' => $profile['label'], 'tone' => $profile['tone']])->values();
                    $homeChurchFilterOptions = $homeChurchOptions->map(fn ($church) => ['value' => (string) $church->id, 'label' => $church->display_name])->values();
                    $stateFilterOptions = collect($states)->map(fn ($state) => ['value' => $state, 'label' => $state])->values();
                @endphp
                <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Name, email, or phone"></div>
                <div class="sm:col-span-2"><x-multi-select-combobox name="tag_ids" label="Tags" :options="$tagFilterOptions" :selected="$filters['tag_ids']" placeholder="Search tags..." empty-text="No tags match this search." /></div>
                <div class="sm:col-span-2"><x-multi-select-combobox name="profiles" label="Profile" :options="$profileFilterOptions" :selected="$filters['profiles']" placeholder="Search profiles..." /></div>
                <div class="sm:col-span-2"><x-multi-select-combobox name="home_church_ids" label="Church" :options="$homeChurchFilterOptions" :selected="$filters['home_church_ids']" placeholder="Search churches..." empty-text="No churches match this search." /></div>
                <div><x-multi-select-combobox name="states" label="State" :options="$stateFilterOptions" :selected="$filters['states']" placeholder="Search states..." /></div>
                <div><x-input-label for="origin" :value="'Origin'" /><select id="origin" name="origin" class="crm-select-dense mt-1"><option value="">All origins</option>@foreach ($origins as $origin)<option value="{{ $origin }}" @selected($filters['origin'] === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
                <div><x-input-label for="has_email" :value="'Email'" /><select id="has_email" name="has_email" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_email'] === 'yes')>Has email</option><option value="no" @selected($filters['has_email'] === 'no')>Missing email</option></select></div>
                <div><x-input-label for="has_phone" :value="'Phone'" /><select id="has_phone" name="has_phone" class="crm-select-dense mt-1"><option value="">All</option><option value="yes" @selected($filters['has_phone'] === 'yes')>Has phone</option><option value="no" @selected($filters['has_phone'] === 'no')>Missing phone</option></select></div>
            </x-slot>
        </x-power-table>
    </div>
</x-app-layout>
