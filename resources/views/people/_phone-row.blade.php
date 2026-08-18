@php
    $type = (string) ($row['type'] ?? '');
    $number = $row['number'] ?? '';
    $international = (bool) ($row['international'] ?? false);
@endphp

<div class="rounded-xl border border-slate-200 bg-slate-50/70 p-2.5" x-data="{ phoneType: @js($type) }" @phone-input-reset.window="if ($event.detail.id === @js($idPrefix.'-phone-'.$index)) phoneType = ''">
    <x-phone-input
        name="phones[{{ $index }}][number]"
        id="{{ $idPrefix }}-phone-{{ $index }}"
        label="Phone number"
        international-name="phones[{{ $index }}][international]"
        :international-value="$international"
        :value="$number"
    >
        <x-slot:action>
            <button type="button" @click="removePhone({{ $index }})" class="inline-flex h-6 w-6 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-200" aria-label="Remove this phone number" title="Remove this phone number">
                <x-lucide-trash-2 class="h-3.5 w-3.5" />
            </button>
        </x-slot:action>
    </x-phone-input>
    <input type="hidden" name="phones[{{ $index }}][type]" :value="phoneType">

    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
        <div class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5" aria-label="Phone type">
            <button type="button" @click="phoneType = phoneType === 'mobile' ? '' : 'mobile'" :aria-pressed="phoneType === 'mobile'" :class="phoneType === 'mobile' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:text-slate-950'" class="rounded-md px-2.5 py-1 text-xs font-semibold transition">Cell</button>
            <button type="button" @click="phoneType = phoneType === 'home' ? '' : 'home'" :aria-pressed="phoneType === 'home'" :class="phoneType === 'home' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:text-slate-950'" class="rounded-md px-2.5 py-1 text-xs font-semibold transition">Home</button>
        </div>

        <button type="button" x-show="phoneCount === 2" @click="preferredPhone = {{ $index }}" :class="preferredPhone === {{ $index }} ? 'text-emerald-700' : 'text-slate-400 hover:text-slate-700'" class="inline-flex items-center gap-1 text-xs font-semibold transition">
            <x-lucide-star class="h-3.5 w-3.5" x-bind:class="preferredPhone === {{ $index }} ? 'fill-current' : ''" />
            <span x-text="preferredPhone === {{ $index }} ? 'Preferred' : 'Make preferred'"></span>
        </button>
    </div>
    <p class="mt-1.5 text-[11px] text-slate-500" x-show="phoneType === ''">No type selected; this number will remain unclassified.</p>
    <x-input-error :messages="$errors->get('phones.'.$index.'.number')" class="mt-1" />
    <x-input-error :messages="$errors->get('phones.'.$index.'.type')" class="mt-1" />
</div>
