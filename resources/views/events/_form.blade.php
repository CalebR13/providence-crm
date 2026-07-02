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
        <x-input-label for="target_audience" :value="'Target audience'" />
        <select id="target_audience" name="target_audience" class="crm-select">
            <option value="">Select audience</option>
            @foreach ($targetAudiences as $audience)
                <option value="{{ $audience }}" @selected(old('target_audience', $event->target_audience) === $audience)>{{ str($audience)->replace('_', ' ')->title() }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('target_audience')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="default_location" :value="'Default location'" />
        <input id="default_location" name="default_location" type="text" value="{{ old('default_location', $event->default_location) }}" class="crm-input">
        <x-input-error :messages="$errors->get('default_location')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="source" :value="'Source'" />
        <input id="source" name="source" type="text" value="{{ old('source', $event->source ?? 'manual') }}" class="crm-input">
        <x-input-error :messages="$errors->get('source')" class="mt-2" />
    </div>

    <label class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3">
        <input type="hidden" name="active" value="0">
        <input type="checkbox" name="active" value="1" class="rounded border-slate-300 text-sky-600 shadow-sm focus:ring-sky-500" @checked(old('active', $event->active ?? true))>
        <span class="text-sm font-semibold text-slate-700">Active event</span>
    </label>
</div>

<div class="mt-8 flex items-center gap-3">
    <button type="submit" class="crm-button-primary">{{ $submitLabel }}</button>
    <a href="{{ $cancelRoute }}" class="crm-button-secondary">Cancel</a>
</div>
