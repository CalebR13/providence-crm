<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>

<aside class="crm-drawer max-w-xl">
    <div class="flex h-full flex-col">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Speakers</p>
                <h3 class="text-lg font-semibold text-slate-950">Add Speaker</h3>
            </div>
            <button type="button" class="crm-toolbar-button" onclick="window.crmDrawers?.closeRecordDrawer()">Esc</button>
        </div>

        <form method="POST" action="{{ route('events.speakers.store', $eventYear) }}" hx-post="{{ route('events.speakers.store', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="flex-1 overflow-y-auto p-5">
            @csrf
            <p class="text-sm text-slate-600">Add a guest speaker from people with a ministry profile. This also creates their guest speaker profile if needed.</p>

            <div class="mt-5 space-y-5">
                <x-person-search-select
                    name="person_id"
                    label="Speaker"
                    :selected="old('person_id')"
                    :search-url="route('search.ministry-people.options')"
                    :search-on-focus="false"
                    :allow-empty="false"
                />

                <div>
                    <x-input-label for="speaker_status" :value="'Status'" />
                    <select id="speaker_status" name="status" class="crm-select" required>
                        @foreach ($speakerStatuses as $status)
                            <option value="{{ $status }}" @selected(old('status', 'potential') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('status')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="speaker_notes" :value="'Notes'" />
                    <textarea id="speaker_notes" name="notes" rows="3" class="crm-input">{{ old('notes') }}</textarea>
                    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                </div>
            </div>

            <button type="submit" class="crm-button-primary mt-5">Add speaker</button>
        </form>
    </div>
</aside>
