@props([
    'name',
    'label',
    'churches',
    'selected' => null,
    'emptyOption' => 'No church selected',
    'createUrl' => null,
])

@php
    $fieldId = str_replace(['[', ']', '.'], ['_', '', '_'], $name);
    $selectedChurch = $churches->firstWhere('id', (int) $selected);
    $churchOptions = $churches->map(fn ($church) => [
        'id' => (string) $church->id,
        'name' => $church->display_name,
        'pastor' => $church->pastor,
        'location' => collect([$church->address_city, $church->address_state])->filter()->join(', '),
    ])->values();
@endphp

<div
    x-data="{
        open: false,
        selected: @js((string) ($selected ?? '')),
        query: @js($selectedChurch?->display_name ?? ''),
        churches: @js($churchOptions),
        get selectedChurch() {
            return this.churches.find((church) => church.id === this.selected) ?? null;
        },
        get filteredChurches() {
            const query = this.query.trim().toLowerCase();

            if (query === '') {
                return this.churches.slice(0, 10);
            }

            return this.churches
                .filter((church) => {
                    const haystack = [church.name, church.pastor, church.location]
                        .filter(Boolean)
                        .join(' ')
                        .toLowerCase();

                    return haystack.includes(query);
                })
                .slice(0, 10);
        },
        selectChurch(church) {
            this.selected = church.id;
            this.query = church.name;
            this.open = false;
        },
        clearSelection() {
            this.selected = '';
            this.query = '';
            this.open = false;
        },
        subtitle(church) {
            return [church.pastor ? `Pastor ${church.pastor}` : null, church.location]
                .filter(Boolean)
                .join(' · ');
        },
    }"
    class="relative"
>
    <x-input-label :for="$fieldId" :value="$label" />
    <input type="hidden" name="{{ $name }}" x-model="selected">
    <div class="relative mt-2" @click.outside="open = false">
        <input
            id="{{ $fieldId }}"
            type="text"
            x-model="query"
            @focus="open = true"
            @input="selected = ''; open = true"
            placeholder="Search churches..."
            class="crm-input"
            autocomplete="off"
        >

        <div x-show="open" x-transition class="absolute z-20 mt-2 w-full overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-950/10">
            <button type="button" @click="clearSelection()" class="block w-full border-b border-slate-100 px-4 py-3 text-left hover:bg-slate-50">
                <p class="text-sm font-medium text-slate-700">{{ $emptyOption }}</p>
                <p class="mt-1 text-xs text-slate-500">Use this when a church is unknown or not applicable.</p>
            </button>

            <template x-if="filteredChurches.length > 0">
                <div class="max-h-64 overflow-y-auto py-1">
                    <template x-for="church in filteredChurches" :key="church.id">
                        <button
                            type="button"
                            @click="selectChurch(church)"
                            class="block w-full px-4 py-3 text-left hover:bg-sky-50"
                            :class="selected === church.id ? 'bg-sky-50 text-sky-700' : ''"
                        >
                            <p class="text-sm font-medium" :class="selected === church.id ? 'text-sky-700' : 'text-slate-700'" x-text="church.name"></p>
                            <p class="mt-1 text-xs" :class="selected === church.id ? 'text-sky-600' : 'text-slate-500'" x-text="subtitle(church)"></p>
                        </button>
                    </template>
                </div>
            </template>

            <p x-show="filteredChurches.length === 0" class="px-4 py-3 text-sm text-slate-500">No churches match this search.</p>

            @if ($createUrl)
                <a href="{{ $createUrl }}" target="_blank" rel="noopener noreferrer" class="block border-t border-slate-100 px-4 py-3 text-sm font-semibold text-sky-700 hover:bg-sky-50">
                    Add new church
                </a>
            @endif
        </div>
    </div>
    <p x-show="selectedChurch && subtitle(selectedChurch)" class="mt-2 text-xs text-slate-500" x-text="subtitle(selectedChurch)"></p>
    <x-input-error :messages="$errors->get($name)" class="mt-2" />
</div>
