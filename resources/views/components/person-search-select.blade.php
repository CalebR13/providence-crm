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
    'required' => false,
    'multiple' => false,
])

@php
    $fieldId = str_replace(['[', ']', '.'], ['_', '', '_'], $name);
    $valueId = $fieldId.'_value_'.substr(md5($name.uniqid('', true)), 0, 8);
    $searchId = $fieldId.'_search_'.substr(md5($valueId), 0, 8);
    $optionsId = $fieldId.'_options_'.substr(md5($searchId), 0, 8);
    $currentUser = auth()->user();
    $canViewRecruiting = (bool) $currentUser?->canAccessSegment('recruiting');
    $selectedValue = $multiple ? '' : (string) ($selected ?? '');
    $contextChurch = in_array($contextChurch, ['any', 'home', 'none'], true) ? $contextChurch : 'any';
    $contextRelations = match ($contextChurch) {
        'home' => ['homeChurch' => fn ($query) => $query->select(['churches.id', 'name', 'senior_pastor_id', 'pastor', 'address_city', 'address_state']), 'homeChurch.seniorPastor:id,first_name,last_name'],
        'none' => [],
        default => ['homeChurch' => fn ($query) => $query->select(['churches.id', 'name', 'senior_pastor_id', 'pastor', 'address_city', 'address_state']), 'homeChurch.seniorPastor:id,first_name,last_name'],
    };
    $selectedPerson = ! $multiple && $selectedValue !== '' && $currentUser
        ? App\Models\Person::query()
            ->select(['id', 'first_name', 'last_name', 'maiden_name', 'birthday', 'home_church_id'])
            ->visibleToUser($currentUser)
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

    if (! $selectedPerson) {
        $selectedValue = '';
    }

    $searchUrl ??= route('search.people.options');
    $inputClass = $dense ? 'crm-input-dense' : 'crm-input';
    $trigger = $searchOnFocus ? 'focus, input changed delay:180ms' : 'input changed delay:180ms';
    $minimumQueryLength = max(0, (int) $minChars);
    $emptyOptionsText = $minimumQueryLength > 0
        ? 'Type at least '.$minimumQueryLength.' letters to search people.'
        : 'Type to search people.';
    $selectedPersonProfileSummaries = $selectedPerson?->profileSummaries(auth()->user()) ?? [];
    $selectedPersonDetails = '';
    $selectedPersonAge = $selectedPerson?->age;
    $emptyOptionsHtml = '<div class="px-4 py-3 text-sm text-slate-500">'.$emptyOptionsText.'</div>';

    if ($selectedPerson) {
        $church = $selectedPerson->homeChurch;
        $churchLabel = $church?->display_name;
        $selectedPersonDetails = collect([
            $churchLabel,
            $church?->seniorPastor ? 'Pastor '.$church->seniorPastor->full_name : null,
            $canViewRecruiting && $selectedPerson->hasActiveRecruitingProfile() && $selectedPerson->recruitingProfile?->grade ? 'Grade '.$selectedPerson->recruitingProfile->grade : null,
        ])->filter()->join(' · ');
    }
@endphp

<div
    class="relative"
    @if ($multiple) data-search-select-mode="multiple" @endif
    x-data="{
        open: false,
        minChars: {{ $minimumQueryLength }},
        query: @js($selectedPerson?->full_name ?? ''),
        activeIndex: -1,
        optionButtons() {
            return Array.from(this.$refs.options?.querySelectorAll('[data-search-select-option][data-value]') ?? []);
        },
        moveOption(direction) {
            const options = this.optionButtons();

            if (options.length === 0) {
                return;
            }

            this.activeIndex = this.activeIndex < 0
                ? (direction > 0 ? 0 : options.length - 1)
                : (this.activeIndex + direction + options.length) % options.length;

            options.forEach((option, index) => {
                const active = index === this.activeIndex;
                option.classList.toggle('bg-sky-50', active);
                option.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            options[this.activeIndex]?.scrollIntoView({ block: 'nearest' });
        },
        selectActiveOption() {
            const options = this.optionButtons();
            const option = options[this.activeIndex >= 0 ? this.activeIndex : 0];

            option?.click();
        },
        resetForNextSearch() {
            this.query = '';
            this.open = false;
            this.activeIndex = -1;
            if (this.$refs.options) this.$refs.options.innerHTML = @js($emptyOptionsHtml);
            this.$nextTick(() => this.$refs.searchInput?.focus());
        },
        clear() {
            const field = document.getElementById('{{ $valueId }}');
            const input = document.getElementById('{{ $searchId }}');
            const options = document.getElementById('{{ $optionsId }}');
            const selection = this.$root.querySelector('[data-search-select-selection]');
            const profilePills = this.$root.querySelector('[data-search-select-profile-pills]');
            const details = this.$root.querySelector('[data-search-select-details]');
            const age = this.$root.querySelector('[data-search-select-age]');

            this.query = '';
            this.open = false;
            this.activeIndex = -1;

            if (field) field.value = '';
            if (selection) selection.classList.add('invisible');
            if (profilePills) profilePills.replaceChildren();
            if (details) {
                details.textContent = '';
                details.hidden = true;
            }
            if (age) {
                age.textContent = '';
                age.hidden = true;
            }
            if (options) options.innerHTML = @js($emptyOptionsHtml);

            this.$root.dispatchEvent(new CustomEvent('search-select-selected', {
                bubbles: true,
                detail: { name: field?.name ?? '{{ $name }}', value: '', label: '' },
            }));

            if (this.$root.dataset.searchSelectHxGet && this.$root.dataset.searchSelectHxTarget && window.htmx) {
                window.htmx.ajax('GET', this.$root.dataset.searchSelectHxGet, {
                    target: this.$root.dataset.searchSelectHxTarget,
                    swap: 'innerHTML',
                    values: { [field?.name ?? '{{ $name }}']: '' },
                });
            }

            this.$nextTick(() => input?.focus());
        },
    }"
    @search-select-selected="query = $event.detail.label ?? query; open = false"
    @if ($multiple) @search-select-multiple-selected="resetForNextSearch()" @endif
    @if ($onSelectedHxGet) data-search-select-hx-get="{{ $onSelectedHxGet }}" @endif
    @if ($onSelectedHxTarget) data-search-select-hx-target="{{ $onSelectedHxTarget }}" @endif
>
    <label for="{{ $searchId }}" class="flex items-center gap-1 text-sm font-semibold text-slate-700">
        {{ $label }}
        @if ($required)
            <span class="text-rose-500" aria-hidden="true">*</span>
        @endif
    </label>
    @if (! $multiple)
        <input id="{{ $valueId }}" type="hidden" name="{{ $name }}" value="{{ $selectedValue }}">
    @endif
    <div class="relative" @click.outside="open = false">
        <input
            id="{{ $searchId }}"
            type="text"
            value="{{ $selectedPerson?->full_name ?? '' }}"
            x-model="query"
            @focus="open = minChars === 0 || $event.target.value.trim().length >= minChars"
            @if ($multiple)
                @input="activeIndex = -1; open = minChars === 0 || $event.target.value.trim().length >= minChars"
                @keydown.arrow-down.prevent="moveOption(1)"
                @keydown.arrow-up.prevent="moveOption(-1)"
                @keydown.enter.stop.prevent="selectActiveOption()"
                @keydown.escape.stop.prevent="open = false"
            @else
                @input="document.getElementById('{{ $valueId }}').value = ''; const selection = $root.querySelector('[data-search-select-selection]'); const profilePills = $root.querySelector('[data-search-select-profile-pills]'); const details = $root.querySelector('[data-search-select-details]'); const age = $root.querySelector('[data-search-select-age]'); if (selection) selection.classList.add('invisible'); if (profilePills) profilePills.replaceChildren(); if (details) { details.textContent = ''; details.hidden = true; } if (age) { age.textContent = ''; age.hidden = true; } open = minChars === 0 || $event.target.value.trim().length >= minChars"
            @endif
            hx-get="{{ $searchUrl }}"
            hx-trigger="{{ $trigger }}"
            hx-target="#{{ $optionsId }}"
            hx-swap="innerHTML"
            @if ($multiple)
                hx-vals='js:{q: this.value, selected: "", empty_label: this.dataset.emptyLabel, exclude_id: this.dataset.excludeId, allow_empty: this.dataset.allowEmpty, min_chars: this.dataset.minChars}'
            @else
                hx-vals='js:{q: this.value, selected: document.getElementById("{{ $valueId }}").value, empty_label: this.dataset.emptyLabel, exclude_id: this.dataset.excludeId, allow_empty: this.dataset.allowEmpty, min_chars: this.dataset.minChars}'
            @endif
            placeholder="Search people..."
            class="{{ $inputClass }} pr-10"
            autocomplete="off"
            @if ($required && ! $multiple) required aria-required="true" @endif
            @if ($autofocus) autofocus @endif
            x-ref="searchInput"
            data-search-select-input
            data-empty-label="{{ $emptyOption }}"
            data-exclude-id="{{ $excludeId }}"
            data-allow-empty="{{ $allowEmpty ? '1' : '0' }}"
            data-min-chars="{{ $minimumQueryLength }}"
        >
        <button
            type="button"
            x-show="query !== ''"
            x-transition.opacity
            @click="clear()"
            class="absolute right-2 top-0 inline-flex h-full w-7 items-center justify-center rounded-full text-slate-400 transition hover:text-slate-700 focus:text-slate-700 focus:outline-none"
            aria-label="Clear person search"
            style="display: none;"
        >
            <span class="inline-flex h-7 w-7 items-center justify-center rounded-full transition hover:bg-slate-100 focus:bg-slate-100">
                <x-lucide-x class="h-4 w-4" />
            </span>
        </button>

        <div x-show="open" x-transition id="{{ $optionsId }}" x-ref="options" class="absolute z-30 mt-2 max-h-72 w-full overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-950/10" style="display: none;">
            {!! $emptyOptionsHtml !!}
        </div>
    </div>

    @if ($showSelectedDetails)
        <div class="mt-2 min-h-[3.25rem] @if (! $selectedPerson) invisible @endif" data-search-select-selection>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-semibold text-slate-900" data-search-select-selection-label>{{ $selectedPerson?->full_name }}</span>
                <span class="text-sm text-slate-500" data-search-select-age @if (! $selectedPersonAge) hidden @endif>{{ $selectedPersonAge ? 'Age '.$selectedPersonAge : '' }}</span>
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
            $subtitle = collect([$churchLabel, $church?->seniorPastor ? 'Pastor '.$church->seniorPastor->full_name : null, $location])->filter()->join(' · ');
        @endphp
        @if ($subtitle !== '')
            <p class="mt-2 text-xs text-slate-500">{{ $subtitle }}</p>
        @endif
    @endif

    <x-input-error :messages="$errorMessages ?? $errors->get($name)" class="mt-2" />
</div>
