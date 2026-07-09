<div id="person-drawer-modal">
    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/40 p-4" onclick="if (event.target === this) document.getElementById('person-drawer-modal')?.replaceChildren()">
        <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Add Activity</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $person->full_name }}</h3>
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" aria-label="Close activity form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form method="POST" action="{{ route('activities.store') }}" hx-post="{{ route('activities.store') }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="person_id" value="{{ $person->id }}">

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="quick-activity-title" :value="'Activity title'" />
                        <input id="quick-activity-title" name="title" type="text" value="{{ old('title', $activity->title) }}" class="crm-input" required autofocus>
                        <x-input-error :messages="$errors->get('title')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="quick-activity-type" :value="'Type'" />
                        <select id="quick-activity-type" name="type" class="crm-select" required>
                            <option value="">Select type</option>
                            @foreach ($types as $value => $label)
                                <option value="{{ $value }}" @selected(old('type', $activity->type) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('type')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="quick-activity-occurred-at" :value="'Date and time'" />
                        <input id="quick-activity-occurred-at" name="occurred_at" type="datetime-local" value="{{ old('occurred_at', \App\Support\DateTimeDisplay::inputValue($activity->occurred_at ?? now())) }}" class="crm-input" required>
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

                    <div class="sm:col-span-2">
                        <x-input-label for="quick-activity-body" :value="'Notes'" />
                        <textarea id="quick-activity-body" name="body" rows="4" class="crm-textarea">{{ old('body', $activity->body) }}</textarea>
                        <x-input-error :messages="$errors->get('body')" class="mt-2" />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <button type="button" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" class="crm-button-secondary">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2"><x-lucide-plus class="h-4 w-4" /> Add activity</button>
                </div>
            </form>
        </div>
    </div>
</div>
