@props([
    'name',
    'label',
    'selected' => null,
    'emptyOption' => 'No church selected',
    'createUrl' => null,
    'searchUrl' => null,
    'dense' => false,
    'onSelectedHxGet' => null,
    'onSelectedHxTarget' => null,
    'searchOnFocus' => true,
    'showLabel' => true,
    'inlineResults' => false,
    'form' => null,
])

@php
    $fieldId = str_replace(['[', ']', '.'], ['_', '', '_'], $name);
    $valueId = $fieldId.'_value_'.substr(md5($name.uniqid('', true)), 0, 8);
    $searchId = $fieldId.'_search_'.substr(md5($valueId), 0, 8);
    $optionsId = $fieldId.'_options_'.substr(md5($searchId), 0, 8);
    $selectedValue = (string) ($selected ?? '');
    $selectedChurch = $selectedValue !== ''
        ? App\Models\Church::query()->select(['id', 'name', 'senior_pastor_id', 'pastor', 'address_city', 'address_state'])->with('seniorPastor:id,first_name,last_name')->find($selectedValue)
        : null;
    $searchUrl ??= route('search.churches.options');
    $inputClass = $dense ? 'crm-input-dense' : 'crm-input';
    $trigger = $searchOnFocus ? 'focus, input changed delay:180ms' : 'input changed delay:180ms';
    $optionsClass = $inlineResults
        ? 'relative mt-2 max-h-72 w-full overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-sm'
        : 'absolute z-30 mt-2 max-h-80 w-full overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-950/10';
    $emptyOptionsHtml = '<div class="px-4 py-3 text-sm text-slate-500">Type at least 2 letters to search churches.</div>';
@endphp

<div
    class="relative"
    x-data="{
        open: false,
        query: @js($selectedChurch?->display_name ?? ''),
        clear() {
            const field = document.getElementById('{{ $valueId }}');
            const input = document.getElementById('{{ $searchId }}');
            const options = document.getElementById('{{ $optionsId }}');

            this.query = '';
            this.open = false;

            if (field) field.value = '';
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
    @if ($onSelectedHxGet) data-search-select-hx-get="{{ $onSelectedHxGet }}" @endif
    @if ($onSelectedHxTarget) data-search-select-hx-target="{{ $onSelectedHxTarget }}" @endif
>
    @if ($showLabel)
        <x-input-label :for="$searchId" :value="$label" />
    @endif
    <input id="{{ $valueId }}" type="hidden" name="{{ $name }}" value="{{ $selectedValue }}" @if ($form) form="{{ $form }}" @endif>
    <div @class(['relative', 'mt-2' => $showLabel]) @click.outside="open = false">
        <input
            id="{{ $searchId }}"
            type="text"
            x-model="query"
            @focus="open = query.trim().length >= 2"
            @input="const field = document.getElementById('{{ $valueId }}'); const hadValue = field?.value !== ''; if (field) field.value = ''; if (hadValue) $root.dispatchEvent(new CustomEvent('search-select-cleared', { bubbles: true, detail: { name: field.name, value: '', label: '' } })); open = $event.target.value.trim().length >= 2"
            hx-get="{{ $searchUrl }}"
            hx-trigger="{{ $trigger }}"
            hx-target="#{{ $optionsId }}"
            hx-swap="innerHTML"
            hx-vals='js:{q: this.value, selected: document.getElementById("{{ $valueId }}").value, empty_label: this.dataset.emptyLabel}'
            placeholder="Search churches..."
            class="{{ $inputClass }} pr-10"
            autocomplete="off"
            data-search-select-input
            data-empty-label="{{ $emptyOption }}"
        >
        <button
            type="button"
            x-show="query !== ''"
            x-transition.opacity
            @click="clear()"
            class="absolute right-2 top-1/2 inline-flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:bg-slate-100 focus:text-slate-700 focus:outline-none"
            aria-label="Clear church search"
            style="display: none;"
        >
            <x-lucide-x class="h-4 w-4" />
        </button>

        <div x-show="open" x-transition id="{{ $optionsId }}" class="{{ $optionsClass }}" style="display: none;">
            {!! $emptyOptionsHtml !!}
        </div>
    </div>

    @if ($selectedChurch)
        @php
            $location = collect([$selectedChurch->address_city, $selectedChurch->address_state])->filter()->join(', ');
            $subtitle = collect([$selectedChurch->seniorPastor ? 'Pastor '.$selectedChurch->seniorPastor->full_name : null, $location])->filter()->join(' · ');
        @endphp
        @if ($subtitle !== '')
            <p class="mt-2 text-xs text-slate-500">{{ $subtitle }}</p>
        @endif
    @endif

    @if ($createUrl)
        <a href="{{ $createUrl }}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-block text-xs font-semibold text-sky-700 hover:text-sky-800">New Church</a>
    @endif

    <x-input-error :messages="$errors->get($name)" class="mt-2" />
</div>
