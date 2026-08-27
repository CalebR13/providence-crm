@props([
    'name' => 'type',
    'label' => 'Type',
    'types' => [],
    'groupedTypes' => [],
    'selected' => null,
    'required' => false,
    'autofocus' => false,
])

@php
    $primaryTypeSlugs = ['call', 'text_sms', 'email'];
    $primaryTypes = collect($primaryTypeSlugs)
        ->mapWithKeys(fn ($slug) => array_key_exists($slug, $types) ? [$slug => $types[$slug]] : [])
        ->all();
    $remainingGroupedTypes = collect($groupedTypes)
        ->map(fn ($items) => collect($items)->reject(fn ($item) => in_array($item['slug'], $primaryTypeSlugs, true))->values())
        ->filter(fn ($items) => $items->isNotEmpty());
    $selectedTypeLabel = $selected
        ? ($types[$selected]
            ?? data_get($remainingGroupedTypes->flatten(1)->firstWhere('slug', $selected), 'name')
            ?? str($selected)->replace('_', ' ')->title())
        : '';
@endphp

<div x-data="{ selectedType: @js($selected), selectedTypeLabel: @js($selectedTypeLabel), moreOpen: false }">
    <input type="hidden" name="{{ $name }}" value="{{ $selected }}" :value="selectedType">
    <label class="flex items-center gap-1 text-sm font-semibold text-slate-700">
        {{ $label }}
        @if ($required)
            <span class="text-rose-500" aria-hidden="true">*</span>
        @endif
    </label>

    <div class="mt-2 flex flex-wrap items-center gap-2">
        @foreach ($primaryTypes as $value => $typeLabel)
            <button type="button" @click="selectedType = @js($value); selectedTypeLabel = @js($typeLabel); moreOpen = false" :class="selectedType === @js($value) ? 'border-cyan-600 bg-cyan-700 text-white shadow-cyan-950/15' : 'border-slate-200 bg-white text-slate-700 hover:border-cyan-200 hover:bg-cyan-50 hover:text-cyan-900'" class="inline-flex h-10 items-center gap-2 rounded-full border px-4 text-sm font-semibold shadow-sm transition" @if ($autofocus && $loop->first) autofocus @endif>
                @if ($value === 'call')
                    <x-lucide-phone class="h-4 w-4" />
                @elseif ($value === 'email')
                    <x-lucide-mail class="h-4 w-4" />
                @else
                    <x-lucide-message-square class="h-4 w-4" />
                @endif
                {{ $typeLabel }}
            </button>
        @endforeach

        @if ($remainingGroupedTypes->isNotEmpty())
            <div class="relative" @click.outside="moreOpen = false">
                <button type="button" @click="moreOpen = ! moreOpen" :class="selectedType && ! @js(array_keys($primaryTypes)).includes(selectedType) ? 'border-cyan-600 bg-cyan-50 text-cyan-900' : 'border-slate-200 bg-white text-slate-700 hover:border-cyan-200 hover:bg-cyan-50 hover:text-cyan-900'" class="inline-flex h-10 items-center gap-2 rounded-full border px-4 text-sm font-semibold shadow-sm transition">
                    <span x-text="selectedType && ! @js(array_keys($primaryTypes)).includes(selectedType) ? selectedTypeLabel : 'More'"></span>
                    <x-lucide-chevron-down class="h-4 w-4" />
                </button>

                <div x-show="moreOpen" x-transition class="absolute right-0 z-40 mt-2 w-80 max-w-[calc(100vw-4rem)] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-950/15" style="display: none;">
                    <div class="max-h-80 overflow-y-auto p-2">
                        @foreach ($remainingGroupedTypes as $category => $items)
                            <div class="px-2 pb-1 pt-2 text-[11px] font-bold uppercase tracking-[0.16em] text-slate-400">{{ str($category)->headline() }}</div>
                            @foreach ($items as $item)
                                <button type="button" @click="selectedType = @js($item['slug']); selectedTypeLabel = @js($item['name']); moreOpen = false" class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-sm text-slate-700 transition hover:bg-sky-50 hover:text-sky-900">
                                    <span>{{ $item['name'] }}</span>
                                    <span x-show="selectedType === @js($item['slug'])" class="text-xs font-semibold text-cyan-700">Selected</span>
                                </button>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>

    <x-input-error :messages="$errors->get($name)" class="mt-2" />
</div>
