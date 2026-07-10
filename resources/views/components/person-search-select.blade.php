@props([
    'name',
    'label',
    'selected' => null,
    'emptyOption' => 'No person selected',
    'searchUrl' => null,
    'excludeId' => null,
    'dense' => false,
    'onSelectedHxGet' => null,
    'onSelectedHxTarget' => null,
    'searchOnFocus' => true,
    'allowEmpty' => true,
    'autofocus' => false,
    'contextChurch' => 'any',
    'minChars' => 0,
    'errorMessages' => null,
    'showSelectedDetails' => false,
])

@php
    $fieldId = str_replace(['[', ']', '.'], ['_', '', '_'], $name);
    $valueId = $fieldId.'_value_'.substr(md5($name.uniqid('', true)), 0, 8);
    $searchId = $fieldId.'_search_'.substr(md5($valueId), 0, 8);
    $optionsId = $fieldId.'_options_'.substr(md5($searchId), 0, 8);
    $selectedValue = (string) ($selected ?? '');
    $contextChurch = in_array($contextChurch, ['any', 'home', 'none'], true) ? $contextChurch : 'any';
    $contextRelations = match ($contextChurch) {
        'home' => ['homeChurch' => fn ($query) => $query->select(['churches.id', 'name', 'pastor', 'address_city', 'address_state'])],
        'none' => [],
        default => ['homeChurch' => fn ($query) => $query->select(['churches.id', 'name', 'pastor', 'address_city', 'address_state'])],
    };
    $selectedPerson = $selectedValue !== ''
        ? App\Models\Person::query()
            ->select(['id', 'first_name', 'last_name', 'maiden_name', 'birthday', 'home_church_id'])
            ->with(array_merge($contextRelations, [
                'recruitingProfile:id,person_id,engagement_stage,hs_grad_year,inactive_at',
                'academicProfile:id,person_id,student_status,pbc_grad_year,completion_status',
                'ministryProfile:id,person_id,primary_role',
                'guestSpeakerProfile:id,person_id',
            ]))
            ->withCount([
                'eventSpeakers as used_speaker_event_count' => fn ($query) => $query->whereIn('status', ['confirmed', 'pending']),
            ])
            ->find($selectedValue)
        : null;
    $searchUrl ??= route('search.people.options');
    $inputClass = $dense ? 'crm-input-dense' : 'crm-input';
    $trigger = $searchOnFocus ? 'focus, input changed delay:180ms' : 'input changed delay:180ms';
    $minimumQueryLength = max(0, (int) $minChars);
    $emptyOptionsText = $minimumQueryLength > 0
        ? 'Type at least '.$minimumQueryLength.' letters to search people.'
        : 'Type to search people.';
    $selectedPersonProfileSummaries = $selectedPerson?->profileSummaries() ?? [];
    $selectedPersonDetails = '';

    if ($selectedPerson) {
        $church = $selectedPerson->homeChurch;
        $churchLabel = $church?->display_name;
        $selectedPersonDetails = collect([
            $churchLabel ? 'Church: '.$churchLabel : null,
            $church?->pastor ? 'Pastor: '.$church->pastor : null,
            $selectedPerson->age ? 'Age '.$selectedPerson->age : null,
            $selectedPerson->recruitingProfile?->grade ? 'Grade '.$selectedPerson->recruitingProfile->grade : null,
        ])->filter()->join(' · ');
    }
@endphp

<div class="relative" x-data="{ open: false, minChars: {{ $minimumQueryLength }} }" @search-select-selected="open = false" @if ($onSelectedHxGet) data-search-select-hx-get="{{ $onSelectedHxGet }}" @endif @if ($onSelectedHxTarget) data-search-select-hx-target="{{ $onSelectedHxTarget }}" @endif>
    <x-input-label :for="$searchId" :value="$label" />
    <input id="{{ $valueId }}" type="hidden" name="{{ $name }}" value="{{ $selectedValue }}">
    <div class="relative mt-2" @click.outside="open = false">
        <input
            id="{{ $searchId }}"
            type="text"
            value="{{ $selectedPerson?->full_name ?? '' }}"
            @focus="open = minChars === 0 || $event.target.value.trim().length >= minChars"
            @input="document.getElementById('{{ $valueId }}').value = ''; const root = $el.closest('[x-data]'); const selection = root?.querySelector('[data-search-select-selection]'); const profilePills = root?.querySelector('[data-search-select-profile-pills]'); const details = root?.querySelector('[data-search-select-details]'); if (selection) selection.hidden = true; if (profilePills) profilePills.replaceChildren(); if (details) { details.textContent = ''; details.hidden = true; } open = minChars === 0 || $event.target.value.trim().length >= minChars"
            hx-get="{{ $searchUrl }}"
            hx-trigger="{{ $trigger }}"
            hx-target="#{{ $optionsId }}"
            hx-swap="innerHTML"
            hx-vals='js:{q: this.value, selected: document.getElementById("{{ $valueId }}").value, empty_label: this.dataset.emptyLabel, exclude_id: this.dataset.excludeId, allow_empty: this.dataset.allowEmpty, min_chars: this.dataset.minChars}'
            placeholder="Search people..."
            class="{{ $inputClass }}"
            autocomplete="off"
            @if ($autofocus) autofocus @endif
            data-search-select-input
            data-empty-label="{{ $emptyOption }}"
            data-exclude-id="{{ $excludeId }}"
            data-allow-empty="{{ $allowEmpty ? '1' : '0' }}"
            data-min-chars="{{ $minimumQueryLength }}"
        >

        <div x-show="open" x-transition id="{{ $optionsId }}" class="absolute z-30 mt-2 max-h-72 w-full overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-950/10" style="display: none;">
            <div class="px-4 py-3 text-sm text-slate-500">{{ $emptyOptionsText }}</div>
        </div>
    </div>

    @if ($showSelectedDetails)
        <div class="mt-2" data-search-select-selection @if (! $selectedPerson) hidden @endif>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-semibold text-slate-900" data-search-select-selection-label>{{ $selectedPerson?->full_name }}</span>
                <span class="flex flex-wrap gap-1.5" data-search-select-profile-pills>
                    @foreach ($selectedPersonProfileSummaries as $summary)
                        <x-profile-summary-pill :summary="$summary" />
                    @endforeach
                </span>
            </div>
            <p class="mt-1 text-sm leading-5 text-slate-600" data-search-select-details @if ($selectedPersonDetails === '') hidden @endif>{{ $selectedPersonDetails }}</p>
        </div>
    @endif

    @if (! $showSelectedDetails && $selectedPerson && $contextChurch !== 'none')
        @php
            $church = $selectedPerson->homeChurch;
            $location = $church ? collect([$church->address_city, $church->address_state])->filter()->join(', ') : '';
            $churchLabel = $contextChurch === 'home' ? $church?->name : $church?->display_name;
            $subtitle = collect([$churchLabel, $church?->pastor ? 'Pastor '.$church->pastor : null, $location])->filter()->join(' · ');
        @endphp
        @if ($subtitle !== '')
            <p class="mt-2 text-xs text-slate-500">{{ $subtitle }}</p>
        @endif
    @endif

    <x-input-error :messages="$errorMessages ?? $errors->get($name)" class="mt-2" />
</div>
