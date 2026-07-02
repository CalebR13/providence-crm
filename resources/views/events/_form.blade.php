@csrf

<div class="grid gap-6 md:grid-cols-2">
    <div>
        <x-input-label for="name" :value="'Event name'" />
        <input id="name" name="name" type="text" value="{{ old('name', $event->name) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="type" :value="'Type'" />
        <select id="type" name="type" class="crm-select" required>
            <option value="">Select type</option>
            @foreach ($types as $type)
                <option value="{{ $type }}" @selected(old('type', $event->type) === $type)>{{ str($type)->replace('_', ' ')->title() }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('type')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="season" :value="'Season'" />
        <input id="season" name="season" type="text" value="{{ old('season', $event->season) }}" class="crm-input" placeholder="Summer 2026">
        <x-input-error :messages="$errors->get('season')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="location" :value="'Location'" />
        <input id="location" name="location" type="text" value="{{ old('location', $event->location) }}" class="crm-input">
        <x-input-error :messages="$errors->get('location')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="starts_at" :value="'Starts at'" />
        <input id="starts_at" name="starts_at" type="datetime-local" value="{{ old('starts_at', optional($event->starts_at)->format('Y-m-d\TH:i')) }}" class="crm-input">
        <x-input-error :messages="$errors->get('starts_at')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="ends_at" :value="'Ends at'" />
        <input id="ends_at" name="ends_at" type="datetime-local" value="{{ old('ends_at', optional($event->ends_at)->format('Y-m-d\TH:i')) }}" class="crm-input">
        <x-input-error :messages="$errors->get('ends_at')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="source" :value="'Source'" />
        <input id="source" name="source" type="text" value="{{ old('source', $event->source ?? 'manual') }}" class="crm-input">
        <x-input-error :messages="$errors->get('source')" class="mt-2" />
    </div>
</div>

<div class="mt-8 flex items-center gap-3">
    <button type="submit" class="crm-button-primary">{{ $submitLabel }}</button>
    <a href="{{ $cancelRoute }}" class="crm-button-secondary">Cancel</a>
</div>
