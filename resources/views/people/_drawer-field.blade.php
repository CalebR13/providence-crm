@php
    $editing = $editing ?? false;
    $fullAddress = collect([
        $person->address_street,
        collect([$person->address_city, $person->address_state, $person->address_zip])->filter()->join(', '),
    ])->filter()->join("\n");

    $fieldMeta = [
        'email' => ['label' => 'Email', 'value' => $person->email ?: 'No email', 'empty' => 'No email'],
        'phone' => ['label' => 'Phone', 'value' => $person->formatted_phone ?: 'No phone', 'empty' => 'No phone'],
        'birthday' => ['label' => 'Birthday', 'value' => optional($person->birthday)->format('M j, Y') ?: 'N/A', 'empty' => 'N/A'],
        'address' => ['label' => 'Address', 'value' => $fullAddress ?: 'N/A', 'empty' => 'N/A'],
    ][$field];

    $fieldId = 'person-field-'.$field;
@endphp

<div id="{{ $fieldId }}" @class([
    'group rounded-xl bg-slate-50 px-3 py-2 transition focus-within:bg-white focus-within:ring-2 focus-within:ring-sky-100',
    'sm:col-span-2' => $field === 'address',
])>
    @if ($editing)
        <form method="POST" action="{{ route('people.drawer.fields.update', [$person, $field]) }}" hx-patch="{{ route('people.drawer.fields.update', [$person, $field]) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="space-y-3">
            @csrf
            <div class="flex items-center gap-2">
                @if ($field === 'email')
                    <x-lucide-mail class="h-4 w-4 shrink-0 text-slate-400" />
                @elseif ($field === 'phone')
                    <x-lucide-phone class="h-4 w-4 shrink-0 text-slate-400" />
                @elseif ($field === 'birthday')
                    <x-lucide-calendar-days class="h-4 w-4 shrink-0 text-slate-400" />
                @else
                    <x-lucide-map-pin class="h-4 w-4 shrink-0 text-slate-400" />
                @endif
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $fieldMeta['label'] }}</p>
            </div>

            @if ($field === 'email')
                <input id="quick-email" name="email" type="email" value="{{ old('email', $person->email) }}" class="crm-input-dense" placeholder="name@example.com" autofocus>
                <x-input-error :messages="$errors->get('email')" />
            @elseif ($field === 'phone')
                @include('people._phone-fields', ['person' => $person, 'idPrefix' => 'drawer-'.$person->id])
            @elseif ($field === 'birthday')
                <input id="quick-birthday" name="birthday" type="date" value="{{ old('birthday', optional($person->birthday)->format('Y-m-d')) }}" class="crm-input-dense" autofocus>
                <x-input-error :messages="$errors->get('birthday')" />
            @else
                <div class="grid gap-2 sm:grid-cols-6">
                    <div class="sm:col-span-6">
                        <input id="quick-address-street" name="address_street" type="text" value="{{ old('address_street', $person->address_street) }}" class="crm-input-dense" placeholder="Street" autofocus>
                        <x-input-error :messages="$errors->get('address_street')" />
                    </div>
                    <div class="sm:col-span-3">
                        <input name="address_city" type="text" value="{{ old('address_city', $person->address_city) }}" class="crm-input-dense" placeholder="City">
                        <x-input-error :messages="$errors->get('address_city')" />
                    </div>
                    <div class="sm:col-span-1">
                        <input name="address_state" type="text" maxlength="2" value="{{ old('address_state', $person->address_state) }}" class="crm-input-dense uppercase" placeholder="ST">
                        <x-input-error :messages="$errors->get('address_state')" />
                    </div>
                    <div class="sm:col-span-2">
                        <input name="address_zip" type="text" value="{{ old('address_zip', $person->address_zip) }}" class="crm-input-dense" placeholder="Zip">
                        <x-input-error :messages="$errors->get('address_zip')" />
                    </div>
                </div>
            @endif

            <div class="flex items-center justify-end gap-2">
                <button type="button" hx-get="{{ route('people.drawer', $person) }}" hx-select="#{{ $fieldId }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">Cancel</button>
                <button type="submit" class="rounded-lg bg-slate-950 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800">Save</button>
            </div>
        </form>
    @else
        <div class="flex items-start gap-2.5">
            @if ($field === 'email')
                <x-lucide-mail class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
            @elseif ($field === 'phone')
                <x-lucide-phone class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
            @elseif ($field === 'birthday')
                <x-lucide-calendar-days class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
            @else
                <x-lucide-map-pin class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
            @endif
            <div class="min-w-0 flex-1">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-medium text-slate-500">{{ $fieldMeta['label'] }}</p>
                    @can(App\Support\PermissionCatalog::PEOPLE_EDIT)<button type="button" hx-get="{{ route('people.drawer.fields.edit', [$person, $field]) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="rounded-md px-1.5 py-0.5 text-[11px] font-semibold text-slate-400 opacity-100 transition hover:bg-white hover:text-sky-700 focus:bg-white focus:text-sky-700 focus:outline-none sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100" aria-label="Edit {{ strtolower($fieldMeta['label']) }}">Edit</button>@endcan
                </div>
                @if ($field === 'phone' && $person->hasTypedPhones())
                    <div class="mt-0.5 space-y-0.5 font-semibold text-slate-950">
                        @if ($person->mobile_phone)
                            <p>{{ $person->formatted_mobile_phone }} <span class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Cell</span>@if ($person->home_phone && $person->preferred_phone_type === 'mobile') <span role="img" aria-label="Preferred" title="Preferred" class="ml-1 inline-flex align-middle text-emerald-700"><x-lucide-star class="h-3 w-3 fill-current" /></span>@endif</p>
                        @endif
                        @if ($person->home_phone)
                            <p>{{ $person->formatted_home_phone }} <span class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Home</span>@if ($person->mobile_phone && $person->preferred_phone_type === 'home') <span role="img" aria-label="Preferred" title="Preferred" class="ml-1 inline-flex align-middle text-emerald-700"><x-lucide-star class="h-3 w-3 fill-current" /></span>@endif</p>
                        @endif
                    </div>
                @else
                    <p @class([
                        'mt-0.5 font-semibold text-slate-950',
                        'break-words' => $field === 'email',
                        'whitespace-pre-line' => $field === 'address',
                        'text-slate-500' => $fieldMeta['value'] === $fieldMeta['empty'],
                    ])>{{ $fieldMeta['value'] }}</p>
                @endif
            </div>
        </div>
    @endif
</div>
