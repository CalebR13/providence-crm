@csrf

<div class="grid gap-6 md:grid-cols-2">
    <div>
        <x-input-label for="name" :value="'Church name'" />
        <input id="name" name="name" type="text" value="{{ old('name', $church->name) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div>
        <x-person-search-select
            name="senior_pastor_id"
            label="Senior pastor"
            :selected="old('senior_pastor_id', $church->senior_pastor_id)"
            empty-option="No linked senior pastor"
            context-church="home"
            min-chars="2"
            :show-selected-details="true"
        />
        <p class="mt-2 text-xs text-slate-500">The selected person must have this church as their home church.</p>
    </div>

    <div class="md:col-span-2">
        <x-input-label for="address_street" :value="'Street'" />
        <input id="address_street" name="address_street" type="text" value="{{ old('address_street', $church->address_street) }}" class="crm-input">
        <x-input-error :messages="$errors->get('address_street')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="address_city" :value="'City'" />
        <input id="address_city" name="address_city" type="text" value="{{ old('address_city', $church->address_city) }}" class="crm-input">
        <x-input-error :messages="$errors->get('address_city')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="address_state" :value="'State'" />
        <input id="address_state" name="address_state" type="text" maxlength="2" value="{{ old('address_state', $church->address_state) }}" class="crm-input uppercase">
        <x-input-error :messages="$errors->get('address_state')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="address_zip" :value="'Zip'" />
        <input id="address_zip" name="address_zip" type="text" value="{{ old('address_zip', $church->address_zip) }}" class="crm-input">
        <x-input-error :messages="$errors->get('address_zip')" class="mt-2" />
    </div>

    <div>
        <x-phone-input name="phone" id="phone" :value="$church->phone" />
        <x-input-error :messages="$errors->get('phone')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="email" :value="'Email'" />
        <input id="email" name="email" type="email" value="{{ old('email', $church->email) }}" class="crm-input">
        <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="website" :value="'Website'" />
        <input id="website" name="website" type="text" inputmode="url" value="{{ old('website', $church->website) }}" class="crm-input" placeholder="example.org">
        <p class="mt-2 text-xs text-slate-500">https:// will be added automatically.</p>
        <x-input-error :messages="$errors->get('website')" class="mt-2" />
    </div>

    <div class="flex items-center pt-7">
        <label class="flex items-center gap-3 rounded-2xl border border-slate-200 px-4 py-3 text-sm font-medium text-slate-700">
            <input type="hidden" name="has_christian_school" value="0">
            <input id="has_christian_school" name="has_christian_school" type="checkbox" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('has_christian_school', $church->has_christian_school))>
            <span>Christian School</span>
        </label>
    </div>
</div>

<div class="mt-8 flex items-center gap-3">
    <button type="submit" class="crm-button-primary">{{ $submitLabel }}</button>
    @if ($cancelDrawerClose ?? false)
        <button type="button" onclick="window.crmDrawers?.closeRecordDrawer()" class="crm-button-secondary">Cancel</button>
    @elseif (isset($cancelDrawerRoute))
        <button type="button" hx-get="{{ $cancelDrawerRoute }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary">Cancel</button>
    @else
        <a href="{{ $cancelRoute }}" class="crm-button-secondary">Cancel</a>
    @endif
</div>
