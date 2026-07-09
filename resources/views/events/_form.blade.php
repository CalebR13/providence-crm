@csrf

<div class="grid gap-6 md:grid-cols-2">
    <div class="md:col-span-2">
        <x-input-label for="event_id" :value="'Event'" />
        <select id="event_id" name="event_id" class="crm-select" required>
            <option value="">Select event</option>
            @foreach ($events as $event)
                <option value="{{ $event->id }}" @selected((string) old('event_id', $eventYear->event_id) === (string) $event->id)>{{ $event->name }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('event_id')" class="mt-2" />
        <p class="mt-2 text-xs text-slate-500">Base events are managed in Settings > Events.</p>
    </div>

    <div>
        <x-input-label for="year" :value="'Year'" />
        <input id="year" name="year" type="number" min="1900" max="2100" value="{{ old('year', $eventYear->year ?: now()->year) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('year')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="status" :value="'Status'" />
        <select id="status" name="status" class="crm-select" required>
            @foreach ($statuses as $status)
                <option value="{{ $status }}" @selected(old('status', $eventYear->status ?: 'planned') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('status')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-input-label for="name" :value="'Display name'" />
        <input id="name" name="name" type="text" value="{{ old('name', $eventYear->name) }}" class="crm-input" placeholder="Optional override, e.g. Youth Conference '26">
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="starts_at" :value="'Starts'" />
        <input id="starts_at" name="starts_at" type="date" value="{{ old('starts_at', \App\Support\LocalDateTime::storedDateInputValue($eventYear->starts_at)) }}" class="crm-input">
        <x-input-error :messages="$errors->get('starts_at')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="ends_at" :value="'Ends'" />
        <input id="ends_at" name="ends_at" type="date" value="{{ old('ends_at', \App\Support\LocalDateTime::storedDateInputValue($eventYear->ends_at)) }}" class="crm-input">
        <x-input-error :messages="$errors->get('ends_at')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-input-label for="location" :value="'Location'" />
        <input id="location" name="location" type="text" value="{{ old('location', $eventYear->location) }}" class="crm-input" placeholder="Optional; can be added later">
        <x-input-error :messages="$errors->get('location')" class="mt-2" />
    </div>

    <input type="hidden" name="source" value="{{ old('source', $eventYear->source ?: 'manual') }}">
</div>

<div class="mt-8 flex items-center gap-3">
    <button type="submit" class="crm-button-primary">{{ $submitLabel }}</button>
    @if ($cancelDrawerClose ?? false)
        <button type="button" class="crm-button-secondary" onclick="window.crmDrawers?.closeRecordDrawer()">Cancel</button>
    @else
        <a href="{{ $cancelRoute }}" class="crm-button-secondary">Cancel</a>
    @endif
</div>
