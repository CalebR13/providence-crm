@php
    $idPrefix ??= 'person';
    $defaultRows = match (true) {
        filled($person->mobile_phone) && filled($person->home_phone) => [
            ['number' => $person->mobile_phone, 'type' => 'mobile', 'international' => \App\Support\PhoneNumber::isInternational($person->mobile_phone)],
            ['number' => $person->home_phone, 'type' => 'home', 'international' => \App\Support\PhoneNumber::isInternational($person->home_phone)],
        ],
        filled($person->mobile_phone) => [['number' => $person->mobile_phone, 'type' => 'mobile', 'international' => \App\Support\PhoneNumber::isInternational($person->mobile_phone)]],
        filled($person->home_phone) => [['number' => $person->home_phone, 'type' => 'home', 'international' => \App\Support\PhoneNumber::isInternational($person->home_phone)]],
        filled($person->phone) => [['number' => $person->phone, 'type' => '', 'international' => \App\Support\PhoneNumber::isInternational($person->phone)]],
        default => [['number' => '', 'type' => '', 'international' => false]],
    };
    $submittedRows = old('phones', $defaultRows);
    $phoneRows = is_array($submittedRows) ? array_values(array_filter($submittedRows, 'is_array')) : $defaultRows;
    $phoneRows[0] ??= ['number' => '', 'type' => '', 'international' => false];
    $phoneRows[1] ??= ['number' => '', 'type' => '', 'international' => false];
    $defaultPreferredIndex = count($defaultRows) > 1 && $person->preferred_phone_type === 'home' ? 1 : 0;
    $preferredIndex = (int) old('preferred_phone_index', $defaultPreferredIndex);
@endphp

<div
    class="space-y-2.5"
    x-data="{
        phoneRows: [true, @js(count(array_filter($phoneRows, fn ($row) => filled($row['number'] ?? null))) > 1)],
        phoneInputIds: [@js($idPrefix.'-phone-0'), @js($idPrefix.'-phone-1')],
        preferredPhone: @js($preferredIndex),
        get phoneCount() { return this.phoneRows.filter(Boolean).length },
        removePhone(index) {
            this.phoneRows[index] = false
            if (this.preferredPhone === index) this.preferredPhone = this.phoneRows[index === 0 ? 1 : 0] ? (index === 0 ? 1 : 0) : 0
        },
        addPhone() {
            const index = this.phoneRows[0] ? 1 : 0
            this.phoneRows[index] = true
            this.$nextTick(() => window.dispatchEvent(new CustomEvent('phone-input-reset', { detail: { id: this.phoneInputIds[index], index } })))
        },
    }"
>
    <template x-if="phoneRows[0]">
        @include('people._phone-row', ['index' => 0, 'row' => $phoneRows[0], 'idPrefix' => $idPrefix])
    </template>

    <template x-if="phoneRows[1]">
        @include('people._phone-row', ['index' => 1, 'row' => $phoneRows[1], 'idPrefix' => $idPrefix])
    </template>

    <div x-show="phoneCount === 0" class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3 py-4 text-center text-xs text-slate-500">No phone numbers. Save to remove the existing number, or add another.</div>

    <button type="button" x-show="phoneCount < 2" class="inline-flex items-center gap-1.5 text-xs font-semibold text-sky-700 hover:text-sky-900" @click="addPhone()">
        <x-lucide-plus class="h-3.5 w-3.5" />
        <span x-text="phoneCount === 0 ? 'Add phone number' : 'Add another number'"></span>
    </button>

    <input type="hidden" name="phone_editor_submitted" value="1">
    <input type="hidden" name="preferred_phone_index" :value="preferredPhone">
    <x-input-error :messages="$errors->get('phones')" />
    <x-input-error :messages="$errors->get('preferred_phone_index')" />
</div>
