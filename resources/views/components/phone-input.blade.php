@props([
    'name' => 'phone',
    'id' => null,
    'label' => 'Phone',
    'value' => null,
    'internationalName' => null,
    'internationalValue' => null,
])

@php
    $id ??= $name;
    $internationalName ??= $name.'_international';
    $isInternational = old($internationalName, $internationalValue ?? \App\Support\PhoneNumber::isInternational($value)) ? true : false;
    $displayValue = old($name, \App\Support\PhoneNumber::format($value));
@endphp

<div x-data="phoneInput(@js($displayValue), @js($isInternational))" @phone-input-fill.window="if ($event.detail.id === @js($id)) fill($event.detail.value ?? '', $event.detail.international ?? false)" @phone-input-reset.window="if ($event.detail.id === @js($id)) fill('', false)">
    <div class="flex items-center justify-between gap-3">
        <x-input-label :for="$id" :value="$label" />
        <div class="flex items-center gap-2">
            <button type="button" class="text-xs font-semibold text-sky-700 hover:text-sky-900" @click="toggleMode()" x-text="international ? 'Use US format' : 'International?'"></button>
            {{ $action ?? '' }}
        </div>
    </div>
    <input type="hidden" name="{{ $internationalName }}" :value="international ? '1' : '0'">
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="tel"
        x-model="phone"
        @input="formatInput()"
        :placeholder="international ? '+44 20 7946 0958' : '503-555-1212'"
        :inputmode="international ? 'tel' : 'numeric'"
        class="crm-input"
    >
    <p class="mt-1 text-xs text-slate-500" x-show="international" x-cloak>Include the country code. International numbers are saved with a leading + when entered.</p>
</div>
