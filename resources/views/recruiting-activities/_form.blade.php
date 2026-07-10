@csrf
<input type="hidden" name="activity_form_context" value="{{ $formContext ?? 'resource_page' }}">

<div class="grid gap-6 md:grid-cols-2">
    <div class="md:col-span-2">
        <x-person-search-select
            name="person_id"
            label="Person"
            :selected="old('person_id', $selectedPersonId)"
            :allow-empty="false"
            :required="true"
            :search-on-focus="false"
            :min-chars="2"
            :error-messages="$errors->get('person_id')"
            context-church="home"
            :show-selected-details="true"
        />
    </div>

    <div>
        <x-input-label for="title" :value="'Activity title'" />
        <input id="title" name="title" type="text" value="{{ old('title', $activity->title) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('title')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="type" :value="'Type'" />
        <select id="type" name="type" class="crm-select" required>
            <option value="">Select type</option>
            @foreach ($types as $value => $label)
                <option value="{{ $value }}" @selected(old('type', $activity->type) === $value)>{{ $label }}</option>
            @endforeach
            @if ($activity->type && ! array_key_exists($activity->type, $types))
                <option value="{{ $activity->type }}" @selected(old('type', $activity->type) === $activity->type)>{{ str($activity->type)->replace('_', ' ')->title() }}</option>
            @endif
        </select>
        <x-input-error :messages="$errors->get('type')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="occurred_at" :value="'Date and time'" />
        <input id="occurred_at" name="occurred_at" type="datetime-local" value="{{ old('occurred_at', \App\Support\LocalDateTime::inputValue($activity->occurred_at ?? now())) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('occurred_at')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-markdown-editor id="body" name="body" :value="old('body', $activity->body)" :rows="5" placeholder="Write activity notes..." />
        <x-input-error :messages="$errors->get('body')" class="mt-2" />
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
