@csrf

<div class="grid gap-6 md:grid-cols-2">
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
        <input id="occurred_at" name="occurred_at" type="datetime-local" value="{{ old('occurred_at', \App\Support\LocalDateTime::inputValue($activity->occurred_at)) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('occurred_at')" class="mt-2" />
    </div>

    <div>
        <x-church-search-select
            name="church_id"
            label="Church connection"
            :selected="old('church_id', $selectedChurchId)"
            empty-option="No church selected"
        />
    </div>

    <div class="md:col-span-2">
        <x-input-label for="body" :value="'Notes'" />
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
