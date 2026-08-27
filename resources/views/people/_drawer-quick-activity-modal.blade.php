<div id="person-drawer-modal">
    @php
        $isEditing = $isEditing ?? false;
        $formAction = $isEditing ? route('activities.update', $activity) : route('activities.store');
        $selectedType = old('type', $activity->type);
        $initialOccurredAt = old('occurred_at', \App\Support\LocalDateTime::local($activity->occurred_at ?? now())?->format('Y-m-d\TH:i'));
    @endphp

    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/45 p-3 sm:p-4" onclick="if (event.target === this) document.getElementById('person-drawer-modal')?.replaceChildren()">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 bg-slate-50/80 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">{{ $isEditing ? 'Edit Activity' : 'Add Activity' }}</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $person->full_name }}</h3>
                    @if ($person->homeChurch)
                        <p class="mt-1 text-xs text-slate-500">{{ $person->homeChurch->display_name }}</p>
                    @endif
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" aria-label="Close activity form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form
                method="POST"
                action="{{ $formAction }}"
                @if ($isEditing) hx-patch="{{ $formAction }}" @else hx-post="{{ $formAction }}" @endif
                hx-target="#person-drawer-modal"
                hx-swap="outerHTML"
                class="max-h-[calc(92vh-5rem)] overflow-y-auto"
            >
                <div class="space-y-5 px-5 pb-5 pt-3">
                    @csrf
                    @if ($isEditing)
                        @method('PATCH')
                    @endif
                    <input type="hidden" name="activity_form_context" value="person_drawer">
                    <input type="hidden" name="person_id" value="{{ $person->id }}">

                    <div>
                        <label for="quick-activity-title" class="flex items-center gap-1 text-sm font-semibold text-slate-700">
                            Activity title
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>
                        <input id="quick-activity-title" name="title" type="text" value="{{ old('title', $activity->title) }}" class="crm-input" required autofocus placeholder="What happened?">
                        <x-input-error :messages="$errors->get('title')" class="mt-2" />
                    </div>

                    <x-activity-type-picker label="Type" :types="$types" :grouped-types="$groupedTypes" :selected="$selectedType" required />

                    <x-activity-date-time name="occurred_at" label="Activity Date/Time" :value="$initialOccurredAt" required />

                    <div>
                        <label for="quick-activity-body" class="text-sm font-semibold text-slate-700">Notes</label>
                        <x-markdown-editor id="quick-activity-body" name="body" :value="old('body', $activity->body)" :rows="4" placeholder="Write activity notes..." />
                        <x-input-error :messages="$errors->get('body')" class="mt-2" />
                    </div>
                </div>

                <div class="sticky bottom-0 flex items-center justify-end gap-2 border-t border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
                    <button type="button" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" class="crm-button-secondary">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2">
                        @if ($isEditing)
                            <x-lucide-save class="h-4 w-4" /> Save activity
                        @else
                            <x-lucide-plus class="h-4 w-4" /> Add activity
                        @endif
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
