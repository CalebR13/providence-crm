@csrf

<div class="grid gap-6 md:grid-cols-2">
    <div>
        <x-input-label for="name" :value="'Church name'" />
        <input id="name" name="name" type="text" value="{{ old('name', $church->name) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="pastor" :value="'Pastor'" />
        <input id="pastor" name="pastor" type="text" value="{{ old('pastor', $church->pastor) }}" class="crm-input">
        <x-input-error :messages="$errors->get('pastor')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="denomination" :value="'Denomination'" />
        <input id="denomination" name="denomination" type="text" value="{{ old('denomination', $church->denomination) }}" class="crm-input">
        <x-input-error :messages="$errors->get('denomination')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="phone" :value="'Phone'" />
        <input id="phone" name="phone" type="text" value="{{ old('phone', $church->phone) }}" class="crm-input">
        <x-input-error :messages="$errors->get('phone')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="city" :value="'City'" />
        <input id="city" name="city" type="text" value="{{ old('city', $church->city) }}" class="crm-input">
        <x-input-error :messages="$errors->get('city')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="state" :value="'State'" />
        <input id="state" name="state" type="text" maxlength="2" value="{{ old('state', $church->state) }}" class="crm-input uppercase">
        <x-input-error :messages="$errors->get('state')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="email" :value="'Email'" />
        <input id="email" name="email" type="email" value="{{ old('email', $church->email) }}" class="crm-input">
        <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="website" :value="'Website'" />
        <input id="website" name="website" type="url" value="{{ old('website', $church->website) }}" class="crm-input" placeholder="https://example.org">
        <x-input-error :messages="$errors->get('website')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-input-label for="notes" :value="'Notes'" />
        <textarea id="notes" name="notes" rows="5" class="crm-textarea">{{ old('notes', $church->notes) }}</textarea>
        <x-input-error :messages="$errors->get('notes')" class="mt-2" />
    </div>
</div>

<div class="mt-8 flex items-center gap-3">
    <button type="submit" class="crm-button-primary">{{ $submitLabel }}</button>
    <a href="{{ $cancelRoute }}" class="crm-button-secondary">Cancel</a>
</div>
