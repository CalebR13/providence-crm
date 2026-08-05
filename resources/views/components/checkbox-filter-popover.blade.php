@props([
    'panel',
    'name',
    'label',
    'options',
    'selected' => [],
    'emptyText' => 'No options available.',
    'width' => 'w-72',
])

@php
    $options = collect($options)->map(fn ($option) => [
        'value' => (string) $option['value'],
        'label' => $option['label'],
    ])->values();
    $selected = collect($selected)->map(fn ($value) => (string) $value)->values();
    $selectedLabels = $options->whereIn('value', $selected)->pluck('label');
    $activeLabel = $selectedLabels->isNotEmpty()
        ? $selectedLabels->first().($selected->count() > 1 ? ' +'.($selected->count() - 1) : '')
        : ($selected->isNotEmpty() ? $selected->count().' selected' : null);
    $labelId = 'campaign-'.$panel.'-filter-label';
    $popoverId = 'campaign-'.$panel.'-filter-popover';
    $optionValues = $options->pluck('value')->all();
@endphp

<div class="relative" @click.outside="open === @js($panel) && (open = null)">
    <button type="button" @click="toggle(@js($panel))" :aria-expanded="(open === @js($panel)).toString()" aria-controls="{{ $popoverId }}" aria-haspopup="true" @class(['crm-chip h-9 border transition hover:border-sky-300 hover:bg-white', 'border-sky-300 bg-sky-50 text-sky-800' => $selected->isNotEmpty()])>{{ $label }}{{ $activeLabel ? ': '.$activeLabel : '' }}</button>
    <div id="{{ $popoverId }}" x-show="open === @js($panel)" x-transition x-data='{ selected: @json($selected) }' class="crm-popover {{ $width }} max-w-[calc(100vw-2rem)] p-0" style="display: none;">
        <template x-for="value in selected.filter((value) => ! @js($optionValues).includes(value))" :key="value">
            <input type="hidden" name="{{ $name }}[]" :value="value">
        </template>
        <div class="max-h-[26rem] overflow-y-auto p-3">
            <div class="flex items-center justify-between gap-3">
                <span id="{{ $labelId }}" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">{{ $label }}</span>
                <span class="flex items-center gap-2">
                    <button type="button" class="text-xs font-semibold text-slate-500 transition hover:text-sky-700 disabled:text-slate-300" :disabled="selected.length === 0" @click="selected = []">Clear</button>
                    <button type="submit" class="crm-button-primary px-3 py-1.5 text-xs">Apply</button>
                </span>
            </div>
            <div role="group" aria-labelledby="{{ $labelId }}" class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                @forelse ($options as $option)
                    <label data-value="{{ $option['value'] }}" class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50" :class="selected.includes($el.dataset.value) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'">
                        <input type="checkbox" name="{{ $name }}[]" value="{{ $option['value'] }}" x-model="selected" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <span>{{ $option['label'] }}</span>
                    </label>
                @empty
                    <p class="px-3 py-2.5 text-sm text-slate-500">{{ $emptyText }}</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
