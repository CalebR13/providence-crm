@csrf

<div class="grid gap-6 md:grid-cols-2">
    <div>
        <x-input-label for="name" :value="'Activity name'" />
        <input id="name" name="name" type="text" value="{{ old('name', $activity->name) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="type" :value="'Type'" />
        <select id="type" name="type" class="crm-select" required>
            <option value="">Select type</option>
            @foreach ($types as $type)
                <option value="{{ $type }}" @selected(old('type', $activity->type) === $type)>{{ $type }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('type')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="date" :value="'Date'" />
        <input id="date" name="date" type="date" value="{{ old('date', optional($activity->date)->format('Y-m-d')) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('date')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="church_id" :value="'Church connection'" />
        <select id="church_id" name="church_id" class="crm-select">
            <option value="">No church selected</option>
            @foreach ($churches as $church)
                <option value="{{ $church->id }}" @selected((string) old('church_id', $activity->church_id) === (string) $church->id)>{{ $church->display_name }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('church_id')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="location" :value="'Location'" />
        <input id="location" name="location" type="text" value="{{ old('location', $activity->location) }}" class="crm-input">
        <x-input-error :messages="$errors->get('location')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="attendee_count" :value="'Attendee count'" />
        <input id="attendee_count" name="attendee_count" type="number" min="0" value="{{ old('attendee_count', $activity->attendee_count) }}" class="crm-input">
        <x-input-error :messages="$errors->get('attendee_count')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-input-label for="notes" :value="'Notes'" />
        <textarea id="notes" name="notes" rows="5" class="crm-textarea">{{ old('notes', $activity->notes) }}</textarea>
        <x-input-error :messages="$errors->get('notes')" class="mt-2" />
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
