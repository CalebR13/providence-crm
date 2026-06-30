@props([
    'name',
    'label',
    'people',
    'selected' => null,
    'emptyOption' => 'No person selected',
])

@php
    $fieldId = str_replace(['[', ']', '.'], ['_', '', '_'], $name);
    $selectedPerson = $people->firstWhere('id', (int) $selected);
    $personOptions = $people->map(function ($person) {
        $church = $person->homeChurch ?? $person->recruitedChurch;

        return [
            'id' => (string) $person->id,
            'name' => trim($person->first_name.' '.$person->last_name),
            'church_name' => $church?->display_name,
            'pastor' => $church?->pastor,
            'location' => $church ? collect([$church->address_city, $church->address_state])->filter()->join(', ') : null,
        ];
    })->values();
@endphp

<div
    x-data="{
        open: false,
        selected: @js((string) ($selected ?? '')),
        query: @js($selectedPerson ? trim($selectedPerson->first_name.' '.$selectedPerson->last_name) : ''),
        people: @js($personOptions),
        get selectedPerson() {
            return this.people.find((person) => person.id === this.selected) ?? null;
        },
        get filteredPeople() {
            const query = this.query.trim().toLowerCase();

            if (query === '') {
                return this.people.slice(0, 10);
            }

            return this.people
                .filter((person) => {
                    const haystack = [person.name, person.church_name, person.pastor, person.location]
                        .filter(Boolean)
                        .join(' ')
                        .toLowerCase();

                    return haystack.includes(query);
                })
                .slice(0, 10);
        },
        selectPerson(person) {
            this.selected = person.id;
            this.query = person.name;
            this.open = false;
        },
        clearSelection() {
            this.selected = '';
            this.query = '';
            this.open = false;
        },
        subtitle(person) {
            return [
                person.church_name,
                person.pastor ? `Pastor ${person.pastor}` : null,
                person.location,
            ].filter(Boolean).join(' · ');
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
            placeholder="Search people..."
            class="crm-input"
            autocomplete="off"
        >

        <div x-show="open" x-transition class="absolute z-20 mt-2 w-full overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-950/10">
            <button type="button" @click="clearSelection()" class="block w-full border-b border-slate-100 px-4 py-3 text-left hover:bg-slate-50">
                <p class="text-sm font-medium text-slate-700">{{ $emptyOption }}</p>
                <p class="mt-1 text-xs text-slate-500">Use this when the spouse is not linked to a person record.</p>
            </button>

            <template x-if="filteredPeople.length > 0">
                <div class="max-h-64 overflow-y-auto py-1">
                    <template x-for="person in filteredPeople" :key="person.id">
                        <button
                            type="button"
                            @click="selectPerson(person)"
                            class="block w-full px-4 py-3 text-left hover:bg-sky-50"
                            :class="selected === person.id ? 'bg-sky-50 text-sky-700' : ''"
                        >
                            <p class="text-sm font-medium" :class="selected === person.id ? 'text-sky-700' : 'text-slate-700'" x-text="person.name"></p>
                            <p class="mt-1 text-xs" :class="selected === person.id ? 'text-sky-600' : 'text-slate-500'" x-text="subtitle(person)"></p>
                        </button>
                    </template>
                </div>
            </template>

            <p x-show="filteredPeople.length === 0" class="px-4 py-3 text-sm text-slate-500">No people match this search.</p>
        </div>
    </div>
    <p x-show="selectedPerson && subtitle(selectedPerson)" class="mt-2 text-xs text-slate-500" x-text="subtitle(selectedPerson)"></p>
    <x-input-error :messages="$errors->get($name)" class="mt-2" />
</div>
