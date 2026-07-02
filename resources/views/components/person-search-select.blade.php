@props([
    'name',
    'label',
    'selected' => null,
    'emptyOption' => 'No person selected',
    'searchUrl' => null,
    'excludeId' => null,
    'dense' => false,
])

@php
    $fieldId = str_replace(['[', ']', '.'], ['_', '', '_'], $name);
    $valueId = $fieldId.'_value_'.substr(md5($name.uniqid('', true)), 0, 8);
    $searchId = $fieldId.'_search_'.substr(md5($valueId), 0, 8);
    $optionsId = $fieldId.'_options_'.substr(md5($searchId), 0, 8);
    $selectedValue = (string) ($selected ?? '');
    $selectedPerson = $selectedValue !== ''
        ? App\Models\Person::query()
            ->select(['id', 'first_name', 'last_name', 'home_church_id', 'recruited_church_id'])
            ->with(['homeChurch:id,name,pastor,address_city,address_state', 'recruitedChurch:id,name,pastor,address_city,address_state'])
            ->find($selectedValue)
        : null;
    $searchUrl ??= route('search.people.options');
    $inputClass = $dense ? 'crm-input-dense' : 'crm-input';
@endphp

<div class="relative" x-data="{ open: false }" @search-select-selected="open = false">
    <x-input-label :for="$searchId" :value="$label" />
    <input id="{{ $valueId }}" type="hidden" name="{{ $name }}" value="{{ $selectedValue }}">
    <div class="relative mt-2" @click.outside="open = false">
        <input
            id="{{ $searchId }}"
            type="text"
            value="{{ $selectedPerson?->full_name ?? '' }}"
            @focus="open = true"
            @input="document.getElementById('{{ $valueId }}').value = ''; open = true"
            hx-get="{{ $searchUrl }}"
            hx-trigger="focus, input changed delay:180ms"
            hx-target="#{{ $optionsId }}"
            hx-swap="innerHTML"
            hx-vals='js:{q: this.value, selected: document.getElementById("{{ $valueId }}").value, empty_label: this.dataset.emptyLabel, exclude_id: this.dataset.excludeId}'
            placeholder="Search people..."
            class="{{ $inputClass }}"
            autocomplete="off"
            data-search-select-input
            data-empty-label="{{ $emptyOption }}"
            data-exclude-id="{{ $excludeId }}"
        >

        <div x-show="open" x-transition id="{{ $optionsId }}" class="absolute z-30 mt-2 max-h-72 w-full overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-950/10" style="display: none;">
            <div class="px-4 py-3 text-sm text-slate-500">Type to search people.</div>
        </div>
    </div>

    @if ($selectedPerson)
        @php
            $church = $selectedPerson->homeChurch ?? $selectedPerson->recruitedChurch;
            $location = $church ? collect([$church->address_city, $church->address_state])->filter()->join(', ') : '';
            $subtitle = collect([$church?->display_name, $church?->pastor ? 'Pastor '.$church->pastor : null, $location])->filter()->join(' · ');
        @endphp
        @if ($subtitle !== '')
            <p class="mt-2 text-xs text-slate-500">{{ $subtitle }}</p>
        @endif
    @endif

    <x-input-error :messages="$errors->get($name)" class="mt-2" />
</div>
