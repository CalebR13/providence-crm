@props([
    'name',
    'label',
    'options' => [],
    'selected' => [],
    'placeholder' => 'Search...',
    'emptyText' => 'No options match this search.',
])

@php
    $fieldId = str_replace(['[', ']', '.'], ['_', '', '_'], $name).'_'.substr(md5($name.uniqid('', true)), 0, 8);
    $items = collect($options)->map(function ($option) {
        if (is_array($option)) {
            return [
                'value' => (string) ($option['value'] ?? ''),
                'label' => (string) ($option['label'] ?? $option['value'] ?? ''),
                'tone' => (string) ($option['tone'] ?? 'default'),
            ];
        }

        return [
            'value' => (string) $option,
            'label' => (string) $option,
            'tone' => 'default',
        ];
    })->filter(fn (array $option) => $option['value'] !== '')->values();
    $selectedValues = collect($selected)->map(fn (mixed $value) => (string) $value)->filter()->values();
@endphp

<div x-data='multiSelectCombobox(@json($items), @json($selectedValues))' class="relative" @click.outside="open = false">
    <x-input-label :for="$fieldId" :value="$label" />

    <template x-for="value in selected" :key="value">
        <input type="hidden" name="{{ $name }}[]" :value="value">
    </template>

    <div class="mt-1 rounded-xl border border-slate-300 bg-white px-2 py-2 shadow-sm focus-within:border-sky-500 focus-within:ring-1 focus-within:ring-sky-500">
        <div class="flex min-h-8 flex-wrap items-center gap-1.5">
            <template x-for="option in selectedOptions()" :key="option.value">
                <span :class="pillClass(option.tone)">
                    <span x-text="option.label"></span>
                    <button type="button" class="ml-1 rounded-full px-1 opacity-70 hover:bg-white/60 hover:opacity-100" @click="remove(option.value)" :aria-label="`Remove ${option.label}`">x</button>
                </span>
            </template>

            <input
                id="{{ $fieldId }}"
                x-model="query"
                @focus="open = true"
                @input="open = true"
                class="min-w-32 flex-1 border-0 bg-transparent px-1 py-1 text-sm text-slate-700 placeholder:text-slate-400 focus:ring-0"
                placeholder="{{ $placeholder }}"
                autocomplete="off"
                role="combobox"
                :aria-expanded="open.toString()"
            >
        </div>
    </div>

    <div x-show="open" x-transition class="absolute z-30 mt-2 max-h-72 w-full overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-950/10" style="display: none;">
        <template x-for="option in filteredOptions()" :key="option.value">
            <button type="button" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left text-sm hover:bg-sky-50" @click="toggle(option.value)">
                <span :class="option.tone === 'default' ? 'font-medium text-slate-700' : pillClass(option.tone)" x-text="option.label"></span>
                <span class="text-xs font-semibold text-sky-700" x-show="isSelected(option.value)">Selected</span>
            </button>
        </template>

        <p x-show="filteredOptions().length === 0" class="px-4 py-3 text-sm text-slate-500">{{ $emptyText }}</p>
    </div>
</div>
