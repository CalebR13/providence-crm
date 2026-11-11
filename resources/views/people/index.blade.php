<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-white">People</h2>
                <p class="mt-1 text-xs text-slate-300">Dense contact directory for filtering, scanning, and follow-up.</p>
            </div>
            @can(App\Support\PermissionCatalog::PEOPLE_EDIT)<x-new-record-button :href="route('people.create')" />@endcan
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
        $selectedStages = collect($filters['interest_levels']);
        $selectedRecruiterValues = collect($filters['recruiter_ids'])->map(fn ($id) => (string) $id)->values();
        $unassignedRecruiterSelected = $selectedRecruiterValues->contains($unassignedRecruiterFilterValue);
        $selectedRecruiterNames = $selectedRecruiterValues
            ->reject(fn ($id) => $id === $unassignedRecruiterFilterValue)
            ->map(fn ($id) => optional($selectedRecruiters->get((int) $id))->name)
            ->filter()
            ->values();
        $selectedRecruiterLabels = collect($unassignedRecruiterSelected ? ['Unassigned'] : [])->merge($selectedRecruiterNames)->values();
        $recruiterFilterOptions = collect([['value' => $unassignedRecruiterFilterValue, 'label' => 'Unassigned']])
            ->merge($recruiterOptions->map(fn ($recruiter) => ['value' => (string) $recruiter->id, 'label' => $recruiter->name]))
            ->values();
        $selectedGradYears = collect($filters['hs_grad_years'])->sortDesc()->values();
        $selectedGradYearGroups = collect($filters['hs_grad_year_groups']);
        $selectedGradYearGroupLabels = $selectedGradYearGroups
            ->map(fn ($group) => $hsGradYearGroupOptions[$group] ?? null)
            ->filter()
            ->values();
        $selectedGradeLabels = $selectedGradYears->map(function ($year) use ($gradYearGradeHints) {
            $hint = $gradYearGradeHints[(int) $year] ?? null;

            return $hint ? $hint.' ('.$year.')' : 'HS '.$year;
        })->merge($selectedGradYearGroupLabels)->values();
        $selectedMajors = collect($filters['majors']);
        $selectedRoleLabels = collect($filters['ministry_role'])
            ->map(fn ($role) => $ministryRoleOptions[$role] ?? null)
            ->filter()
            ->values();
        $selectedEvents = $eventOptions->whereIn('id', collect($filters['event_year_ids'])->map(fn ($id) => (int) $id));
        $selectedEventLabels = $selectedEvents->map(fn ($eventYear) => $eventYear->display_name)->values();
        $selectedCampaigns = $campaignOptions->whereIn('id', collect($filters['campaign_ids'])->map(fn ($id) => (int) $id));
        $selectedCampaignLabels = $selectedCampaigns->pluck('name')->values();
        $roleLabel = $selectedRoleLabels->isNotEmpty() ? $selectedRoleLabels->first().($selectedRoleLabels->count() > 1 ? ' +'.($selectedRoleLabels->count() - 1) : '') : null;
        $eventLabel = $selectedEventLabels->isNotEmpty() ? str($selectedEventLabels->first())->limit(24).($selectedEventLabels->count() > 1 ? ' +'.($selectedEventLabels->count() - 1) : '') : null;
        $campaignLabel = $selectedCampaignLabels->isNotEmpty() ? str($selectedCampaignLabels->first())->limit(24).($selectedCampaignLabels->count() > 1 ? ' +'.($selectedCampaignLabels->count() - 1) : '') : null;
        $profileLabel = $selectedProfiles->isNotEmpty() ? $selectedProfiles->take(1)->join(', ').($selectedProfiles->count() > 1 ? ' +'.($selectedProfiles->count() - 1) : '') : null;
        $tagLabel = $selectedTags->isNotEmpty() ? $selectedTags->pluck('name')->take(1)->join(', ').($selectedTags->count() > 1 ? ' +'.($selectedTags->count() - 1) : '') : null;
        $churchLabel = $selectedHomeChurches->isNotEmpty()
            ? str($selectedHomeChurches->first())->limit(24).($selectedHomeChurches->count() > 1 ? ' +'.($selectedHomeChurches->count() - 1) : '')
            : match ($filters['church_status']) {
                'has' => 'Has Church',
                'none' => 'No Church',
                default => null,
            };
        $stateLabel = $filters['states'] !== [] ? collect($filters['states'])->take(1)->join(', ').(count($filters['states']) > 1 ? ' +'.(count($filters['states']) - 1) : '') : null;
        $stageLabel = $selectedStages->isNotEmpty() ? $selectedStages->take(1)->join(', ').($selectedStages->count() > 1 ? ' +'.($selectedStages->count() - 1) : '') : null;
        $recruiterLabel = $selectedRecruiterLabels->isNotEmpty() ? str($selectedRecruiterLabels->first())->limit(24).($selectedRecruiterLabels->count() > 1 ? ' +'.($selectedRecruiterLabels->count() - 1) : '') : null;
        $gradeLabel = $selectedGradeLabels->isNotEmpty() ? $selectedGradeLabels->take(1)->join(', ').($selectedGradeLabels->count() > 1 ? ' +'.($selectedGradeLabels->count() - 1) : '') : null;
        $majorLabel = $selectedMajors->isNotEmpty() ? $selectedMajors->take(1)->join(', ').($selectedMajors->count() > 1 ? ' +'.($selectedMajors->count() - 1) : '') : null;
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
            $selectedTags->isNotEmpty() ? 'Tags: '.$selectedTags->pluck('name')->join(', ') : null,
            $selectedProfiles->isNotEmpty() ? 'Profile: '.$selectedProfiles->join(', ') : null,
            $selectedHomeChurches->isNotEmpty() ? 'Church: '.$selectedHomeChurches->join(', ') : null,
            $selectedHomeChurches->isEmpty() && $filters['church_status'] === 'has' ? 'Church: Has Church' : null,
            $selectedHomeChurches->isEmpty() && $filters['church_status'] === 'none' ? 'Church: No Church' : null,
            $filters['states'] !== [] ? 'State: '.collect($filters['states'])->join(', ') : null,
            $filters['origin'] !== '' ? 'Origin: '.str($filters['origin'])->replace('_', ' ')->title() : null,
            $selectedStages->isNotEmpty() ? 'Stage: '.$selectedStages->join(', ') : null,
            $selectedRecruiterLabels->isNotEmpty() ? 'Recruiter: '.$selectedRecruiterLabels->join(', ') : null,
            $selectedGradeLabels->isNotEmpty() ? 'Grade: '.$selectedGradeLabels->join(', ') : null,
            $selectedMajors->isNotEmpty() ? 'Majors: '.$selectedMajors->join(', ') : null,
            $filters['gender'] !== '' ? 'Gender: '.str($filters['gender'])->title() : null,
            $filters['age_min'] !== '' || $filters['age_max'] !== '' ? 'Age: '.($filters['age_min'] ?: '0').' - '.($filters['age_max'] ?: 'any') : null,
            $selectedRoleLabels->isNotEmpty() ? 'Role: '.$selectedRoleLabels->join(', ') : null,
            $selectedEventLabels->isNotEmpty() ? 'Event: '.$selectedEventLabels->join(', ') : null,
            $selectedCampaignLabels->isNotEmpty() ? 'Campaign: '.$selectedCampaignLabels->join(', ') : null,
            $contactFilter === 'complete_contact' ? 'Has email and phone' : null,
            $contactFilter === 'missing_both' ? 'Missing contact' : null,
            $contactFilter === 'has_email' ? 'Has email' : null,
            $contactFilter === 'missing_email' ? 'Missing email' : null,
            $contactFilter === 'has_phone' ? 'Has phone' : null,
            $contactFilter === 'missing_phone' ? 'Missing phone' : null,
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
            :active-filters="collect()"
            print-title="People"
            print-description="Dense contact directory for filtering, scanning, and follow-up."
            :print-filters="$activeFilters"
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
            :create-url="auth()->user()->can(App\Support\PermissionCatalog::PEOPLE_EDIT) ? route('people.create') : ''"
            :create-drawer-url="auth()->user()->can(App\Support\PermissionCatalog::PEOPLE_EDIT) ? route('people.drawer.create') : ''"
            create-drawer-key="people.create"
            :bulk-email-url="route('people.bulk-emails')"
            :bulk-export-url="route('people.bulk-export')"
            :bulk-apply-tag-url="route('people.bulk-apply-tag')"
            :bulk-broadcast-url="route('people.bulk-broadcast')"
            :bulk-tag-options="$tagOptions"
            :bulk-campaign-url="route('people.bulk-campaign')"
            :campaign-enrollment-campaigns="$campaignEnrollmentCampaigns"
            :campaign-enrollment-callers="$campaignEnrollmentCallers"
            filter-heading="People directory"
            selectable
        >
            @foreach ($people as $person)
                @php
                    $profileSummaries = $person->profileSummaries(auth()->user());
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
                            @case('gender')<td>{{ $person->gender ? str($person->gender)->title() : 'N/A' }}</td>@break
                            @case('age')<td>{{ $person->age ?? 'N/A' }}</td>@break
                            @case('profiles')
                                <td class="min-w-64">
                                    <div class="flex flex-wrap gap-1.5">
                                        @forelse ($profileSummaries as $summary)
                                            <x-profile-summary-pill :summary="$summary" />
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
                                <td title="{{ collect([$person->homeChurch?->display_name, $person->homeChurch?->seniorPastor?->full_name])->filter()->join(' · ') }}">
                                    @if ($church = $person->homeChurch)
                                        <a href="{{ route('churches.show', $church) }}" hx-get="{{ route('churches.drawer', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $church->id }}" class="font-medium text-slate-700 hover:text-sky-700">{{ str($church->shortened_name)->limit(36) }}</a>
                                        @if ($pastor = $church->seniorPastor)
                                            <span class="text-slate-300">·</span>
                                            <a href="{{ route('people.show', $pastor) }}" hx-get="{{ route('people.drawer', ['person' => $pastor, 'snapshot' => 'ministry']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $pastor->id }}" class="text-xs text-slate-500 hover:text-sky-700">{{ $pastor->full_name }}</a>
                                        @endif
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

            <x-slot name="filtersBar">
                <form
                    method="GET"
                    action="{{ route('people.index') }}"
                    x-data='{
                        open: null,
                        toggle(panel) {
                            const opening = this.open !== panel;
                            this.open = opening ? panel : null;

                            if (opening && panel === "church") {
                                this.$nextTick(() => document.body.dispatchEvent(new CustomEvent("load-people-church-options")));
                            }
                        }
                    }'
                    @keydown.escape.window="open = null"
                    class="flex flex-wrap items-center gap-2"
                >
                    <input type="hidden" name="search" value="{{ $filters['search'] }}">
                    @foreach ($selectedColumns as $column)<input type="hidden" name="columns[]" value="{{ $column }}">@endforeach
                    <input type="hidden" name="sort" value="{{ $sort['column'] }}"><input type="hidden" name="direction" value="{{ $sort['direction'] }}"><input type="hidden" name="per_page" value="{{ $perPage }}">

                    <div class="relative" @click.outside="open === 'profiles' && (open = null)">
                        <button type="button" @click="toggle('profiles')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedProfiles->isNotEmpty()])>Profiles{{ $profileLabel ? ': '.$profileLabel : '' }}</button>
                        <div x-show="open === 'profiles'" x-transition x-data='{ selectedProfiles: @json(collect($filters['profiles'])->values()) }' class="crm-popover w-72 p-0" style="display: none;">
                            <div class="max-h-[26rem] overflow-y-auto p-3">
                                <div class="flex items-center justify-between gap-3"><span id="people-profiles-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Profiles</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="selectedProfiles.length === 0" @click="selectedProfiles = []">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div>
                                <div role="group" aria-labelledby="people-profiles-filter-label" class="mt-3 overflow-hidden rounded-xl border border-slate-200 bg-white">
                                    @foreach ($profileOptions as $value => $profile)
                                        <label data-value="{{ $value }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedProfiles.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="profiles[]" value="{{ $value }}" x-model="selectedProfiles" @checked(collect($filters['profiles'])->contains($value)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $profile['label'] }}</span></label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="relative" @click.outside="open === 'contact' && (open = null)">
                        <button type="button" @click="toggle('contact')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $contactFilter !== ''])>@switch($contactFilter)@case('complete_contact') Contact: Complete @break @case('missing_both') Contact: Missing both @break @case('has_email') Contact: Has email @break @case('missing_email') Contact: Missing email @break @case('has_phone') Contact: Has phone @break @case('missing_phone') Contact: Missing phone @break @default Contact @endswitch</button>
                        <div x-show="open === 'contact'" x-transition x-data='{ hasEmail: @json($filters['has_email']), hasPhone: @json($filters['has_phone']) }' class="crm-popover w-72 p-0" style="display: none;">
                            <div class="grid gap-3 p-3"><div class="flex items-center justify-between gap-3"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Contact</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="hasEmail === '' && hasPhone === ''" @click="hasEmail = ''; hasPhone = ''">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><label class="block"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Email</span><select name="has_email" x-model="hasEmail" class="crm-select-dense mt-1"><option value="">Any email status</option><option value="yes">Has email</option><option value="no">Missing email</option></select></label><label class="block"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Phone</span><select name="has_phone" x-model="hasPhone" class="crm-select-dense mt-1"><option value="">Any phone status</option><option value="yes">Has phone</option><option value="no">Missing phone</option></select></label></div>
                        </div>
                    </div>

                    <div class="relative" @click.outside="open === 'person' && (open = null)">
                        <button type="button" @click="toggle('person')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['gender'] !== '' || $filters['age_min'] !== '' || $filters['age_max'] !== ''])>Person{{ $filters['gender'] !== '' ? ': '.str($filters['gender'])->title() : ($filters['age_min'] !== '' || $filters['age_max'] !== '' ? ': Age' : '') }}</button>
                        <div x-show="open === 'person'" x-transition x-data='{ gender: @json($filters['gender']), ageMin: @json($filters['age_min']), ageMax: @json($filters['age_max']) }' class="crm-popover w-80 p-0" style="display: none;"><div class="grid grid-cols-2 gap-3 p-3"><div class="col-span-2 flex items-center justify-between gap-3"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Person</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="gender === '' && ageMin === '' && ageMax === ''" @click="gender = ''; ageMin = ''; ageMax = ''">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><label class="col-span-2 block"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Gender</span><select name="gender" x-model="gender" class="crm-select-dense mt-1"><option value="">Any gender</option>@foreach (App\Models\Person::GENDERS as $gender)<option value="{{ $gender }}">{{ str($gender)->title() }}</option>@endforeach</select></label><label class="block"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Age min</span><input type="number" name="age_min" min="0" max="120" x-model="ageMin" class="crm-input-dense mt-1" placeholder="Any"></label><label class="block"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Age max</span><input type="number" name="age_max" min="0" max="120" x-model="ageMax" class="crm-input-dense mt-1" placeholder="Any"></label></div></div>
                    </div>

                    <div class="relative" @click.outside="open === 'church' && (open = null)">
                        <button type="button" @click="toggle('church')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedHomeChurches->isNotEmpty() || $filters['church_status'] !== ''])>Church{{ $churchLabel ? ': '.$churchLabel : '' }}</button>
                        <div x-show="open === 'church'" x-transition class="crm-popover w-[30rem] p-0" style="display: none;">
                            <div class="max-h-[26rem] overflow-y-auto p-3">
                                <div
                                    hx-get="{{ route('people.church-options', request()->query()) }}"
                                    hx-trigger="load-people-church-options from:body once"
                                    hx-swap="innerHTML"
                                >
                                    <input type="hidden" name="church_status" value="{{ $filters['church_status'] }}">
                                    @foreach ($filters['home_church_ids'] as $churchId)
                                        <input type="hidden" name="home_church_ids[]" value="{{ $churchId }}">
                                    @endforeach
                                    <p class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-500">Open the church filter to search churches.</p>
                                </div>
                            </div>
                            <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50 px-4 py-3">
                                <button type="button" class="text-sm font-semibold text-slate-500 transition hover:text-sky-700" @click="window.dispatchEvent(new CustomEvent('clear-people-churches'))">Clear</button>
                                <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                            </div>
                        </div>
                    </div>

                    <div class="relative" @click.outside="open === 'state' && (open = null)">
                        <button type="button" @click="toggle('state')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['states'] !== []])>State{{ $stateLabel ? ': '.$stateLabel : '' }}</button>
                        <div x-show="open === 'state'" x-transition x-data='{ selectedStates: @json(collect($filters['states'])->values()) }' class="crm-popover w-64 p-0" style="display: none;"><div class="max-h-[26rem] overflow-y-auto p-3"><div class="flex items-center justify-between gap-3"><span id="people-state-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">State</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="selectedStates.length === 0" @click="selectedStates = []">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><div role="group" aria-labelledby="people-state-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">@foreach ($states as $state)<label data-value="{{ $state }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedStates.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="states[]" value="{{ $state }}" x-model="selectedStates" @checked(collect($filters['states'])->contains($state)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $state }}</span></label>@endforeach</div></div></div>
                    </div>

                    <div class="relative" @click.outside="open === 'origin' && (open = null)">
                        <button type="button" @click="toggle('origin')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $filters['origin'] !== ''])>Origin{{ $filters['origin'] !== '' ? ': '.str($filters['origin'])->replace('_', ' ')->title() : '' }}</button>
                        <div x-show="open === 'origin'" x-transition x-data='{ origin: @json($filters['origin']) }' class="crm-popover w-72 p-0" style="display: none;"><div class="grid gap-3 p-3"><div class="flex items-center justify-between gap-3"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Origin</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="origin === ''" @click="origin = ''">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><select name="origin" x-model="origin" class="crm-select-dense"><option value="">All origins</option>@foreach ($origins as $origin)<option value="{{ $origin }}">{{ str($origin)->replace('_', ' ')->title() }}</option>@endforeach</select></div></div>
                    </div>

                    <div class="relative" @click.outside="open === 'recruiting' && (open = null)">
                        <button type="button" @click="toggle('recruiting')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedStages->isNotEmpty() || $selectedRecruiterLabels->isNotEmpty() || $selectedGradeLabels->isNotEmpty() || $selectedMajors->isNotEmpty()])>Recruiting{{ $stageLabel ? ': '.$stageLabel : ($recruiterLabel ? ': '.$recruiterLabel : ($gradeLabel ? ': '.$gradeLabel : ($majorLabel ? ': '.$majorLabel : ''))) }}</button>
                        <div x-show="open === 'recruiting'" x-transition x-data='{ selectedStages: @json($selectedStages->values()), selectedRecruiters: @json($selectedRecruiterValues), selectedGradYears: @json($selectedGradYears->map(fn ($year) => (string) $year)->values()), selectedGradYearGroups: @json($selectedGradYearGroups->values()), selectedMajors: @json($selectedMajors->values()) }' class="crm-popover w-[34rem] p-0" style="display: none;"><div class="grid max-h-[30rem] gap-4 overflow-y-auto p-3"><div class="flex items-center justify-between gap-3"><span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Recruiting</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="selectedStages.length === 0 && selectedRecruiters.length === 0 && selectedGradYears.length === 0 && selectedGradYearGroups.length === 0 && selectedMajors.length === 0" @click="selectedStages = []; selectedRecruiters = []; selectedGradYears = []; selectedGradYearGroups = []; selectedMajors = []">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><div class="grid gap-3 md:grid-cols-2"><div><p id="people-stage-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Stage</p><div role="group" aria-labelledby="people-stage-filter-label" class="mt-1 max-h-48 overflow-y-auto rounded-xl border border-slate-200 bg-white">@foreach ($interestLevels as $stage)<label data-value="{{ $stage }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedStages.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="interest_levels[]" value="{{ $stage }}" x-model="selectedStages" @checked($selectedStages->contains($stage)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $stage }}</span></label>@endforeach</div></div><div><p id="people-recruiter-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Recruiter</p><div role="group" aria-labelledby="people-recruiter-filter-label" class="mt-1 max-h-48 overflow-y-auto rounded-xl border border-slate-200 bg-white">@foreach ($recruiterFilterOptions as $recruiterOption)<label data-value="{{ $recruiterOption['value'] }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedRecruiters.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="recruiter_ids[]" value="{{ $recruiterOption['value'] }}" x-model="selectedRecruiters" @checked($selectedRecruiterValues->contains($recruiterOption['value'])) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span class="truncate">{{ $recruiterOption['label'] }}</span></label>@endforeach</div></div><div><p id="people-grade-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Grade</p><div role="group" aria-labelledby="people-grade-filter-label" class="mt-1 max-h-48 overflow-y-auto rounded-xl border border-slate-200 bg-white">@forelse ($hsGradYears as $year)@php($gradeHint = $gradYearGradeHints[(int) $year] ?? null)<label data-value="{{ $year }}" class="flex cursor-pointer items-center justify-between gap-3 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedGradYears.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><span class="flex min-w-0 items-center gap-2"><input type="checkbox" name="hs_grad_years[]" value="{{ $year }}" x-model="selectedGradYears" @checked($selectedGradYears->contains((int) $year)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $year }}</span></span>@if ($gradeHint)<span class="shrink-0 text-xs font-semibold text-slate-500">{{ $gradeHint }}</span>@endif</label>@empty<p class="px-3 py-2.5 text-sm text-slate-500">No grad years available.</p>@endforelse @foreach ($hsGradYearGroupOptions as $group => $label)<label data-value="{{ $group }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedGradYearGroups.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="hs_grad_year_groups[]" value="{{ $group }}" x-model="selectedGradYearGroups" @checked($selectedGradYearGroups->contains($group)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $label }}</span></label>@endforeach</div></div><div><p id="people-majors-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Majors</p><div role="group" aria-labelledby="people-majors-filter-label" class="mt-1 max-h-48 overflow-y-auto rounded-xl border border-slate-200 bg-white">@foreach ($majors as $major)<label data-value="{{ $major }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedMajors.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="majors[]" value="{{ $major }}" x-model="selectedMajors" @checked($selectedMajors->contains($major)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $major }}</span></label>@endforeach</div></div></div></div></div>
                    </div>

                    <div class="relative" @click.outside="open === 'role' && (open = null)">
                        <button type="button" @click="toggle('role')" :aria-expanded="(open === 'role').toString()" aria-controls="people-role-filter-popover" aria-haspopup="true" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedRoleLabels->isNotEmpty()])>Role{{ $roleLabel ? ': '.$roleLabel : '' }}</button>
                        <div id="people-role-filter-popover" x-show="open === 'role'" x-transition x-data='{ selectedRoles: @json(collect($filters['ministry_role'])->values()) }' class="crm-popover w-72 max-w-[calc(100vw-2rem)] p-0" style="display: none;"><div class="max-h-[26rem] overflow-y-auto p-3"><div class="flex items-center justify-between gap-3"><span id="people-role-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Role</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="selectedRoles.length === 0" @click="selectedRoles = []">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><div role="group" aria-labelledby="people-role-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">@foreach ($ministryRoleOptions as $value => $label)<label data-value="{{ $value }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedRoles.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="ministry_role[]" value="{{ $value }}" x-model="selectedRoles" @checked(collect($filters['ministry_role'])->contains($value)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $label }}</span></label>@endforeach</div></div></div>
                    </div>

                    <div class="relative" @click.outside="open === 'event' && (open = null)">
                        <button type="button" @click="toggle('event')" :aria-expanded="(open === 'event').toString()" aria-controls="people-event-filter-popover" aria-haspopup="true" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedEventLabels->isNotEmpty()])>Event{{ $eventLabel ? ': '.$eventLabel : '' }}</button>
                        <div id="people-event-filter-popover" x-show="open === 'event'" x-transition x-data='{ selectedEvents: @json(collect($filters['event_year_ids'])->map(fn ($id) => (string) $id)->values()) }' class="crm-popover w-[28rem] max-w-[calc(100vw-2rem)] p-0" style="display: none;">
                            <div class="max-h-[26rem] overflow-y-auto p-3">
                                <div class="flex items-center justify-between gap-3"><span id="people-event-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Attended event</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="selectedEvents.length === 0" @click="selectedEvents = []">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div>
                                <div role="group" aria-labelledby="people-event-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                                    @forelse ($eventOptions as $eventYear)
                                        <label data-value="{{ $eventYear->id }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedEvents.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="event_year_ids[]" value="{{ $eventYear->id }}" x-model="selectedEvents" @checked(collect($filters['event_year_ids'])->map(fn ($id) => (string) $id)->contains((string) $eventYear->id)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $eventYear->display_name }}</span></label>
                                    @empty
                                        <p class="px-3 py-2.5 text-sm text-slate-500">No events available.</p>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="relative" @click.outside="open === 'campaign' && (open = null)">
                        <button type="button" @click="toggle('campaign')" :aria-expanded="(open === 'campaign').toString()" aria-controls="people-campaign-filter-popover" aria-haspopup="true" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedCampaignLabels->isNotEmpty()])>Campaign{{ $campaignLabel ? ': '.$campaignLabel : '' }}</button>
                        <div id="people-campaign-filter-popover" x-show="open === 'campaign'" x-transition x-data='{ selectedCampaigns: @json(collect($filters['campaign_ids'])->map(fn ($id) => (string) $id)->values()) }' class="crm-popover w-[28rem] max-w-[calc(100vw-2rem)] p-0" style="display: none;">
                            <div class="max-h-[26rem] overflow-y-auto p-3">
                                <div class="flex items-center justify-between gap-3"><span id="people-campaign-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Campaign member</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="selectedCampaigns.length === 0" @click="selectedCampaigns = []">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div>
                                <div role="group" aria-labelledby="people-campaign-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                                    @forelse ($campaignOptions as $campaign)
                                        <label data-value="{{ $campaign->id }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedCampaigns.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="campaign_ids[]" value="{{ $campaign->id }}" x-model="selectedCampaigns" @checked(collect($filters['campaign_ids'])->map(fn ($id) => (string) $id)->contains((string) $campaign->id)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $campaign->name }}</span></label>
                                    @empty
                                        <p class="px-3 py-2.5 text-sm text-slate-500">No campaigns available.</p>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="relative" @click.outside="open === 'tags' && (open = null)">
                        <button type="button" @click="toggle('tags')" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selectedTags->isNotEmpty()])>Tags{{ $tagLabel ? ': '.$tagLabel : '' }}</button>
                        <div x-show="open === 'tags'" x-transition x-data='{ selectedTags: @json(collect($filters['tag_ids'])->map(fn ($id) => (string) $id)->values()) }' class="crm-popover w-[28rem] p-0" style="display: none;"><div class="max-h-[26rem] overflow-y-auto p-3"><div class="flex items-center justify-between gap-3"><span id="people-tags-filter-label" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Tags</span><span class="flex items-center gap-2"><button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="selectedTags.length === 0" @click="selectedTags = []">Clear</button><button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button></span></div><div role="group" aria-labelledby="people-tags-filter-label" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">@forelse ($tagOptions as $tag)<label data-value="{{ $tag->id }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selectedTags.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"><input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" x-model="selectedTags" @checked(collect($filters['tag_ids'])->map(fn ($id) => (string) $id)->contains((string) $tag->id)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"><span>{{ $tag->name }}</span></label>@empty<p class="px-3 py-2.5 text-sm text-slate-500">No tags available.</p>@endforelse</div></div></div>
                    </div>

                    @if ($activeFilters->isNotEmpty())
                        <a href="{{ route('people.index', ['per_page' => $perPage, 'columns' => $selectedColumns, 'sort' => $sort['column'], 'direction' => $sort['direction']]) }}" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 shadow-sm shadow-slate-950/5 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900"><x-lucide-x class="h-3.5 w-3.5 text-slate-400" />Clear</a>
                    @endif
                </form>
            </x-slot>
        </x-power-table>
    </div>
</x-app-layout>
