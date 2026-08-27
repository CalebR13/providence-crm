<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl">
    @php
        $selectedType = old('type', $activity->type);
        $initialOccurredAt = old('occurred_at', \App\Support\LocalDateTime::local($activity->occurred_at ?? now())?->format('Y-m-d\TH:i'));
    @endphp

    <div class="flex h-full flex-col">
        <div class="border-b border-slate-200 bg-slate-50/80 px-5 py-4">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">New Activity</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">Log recruiting activity</h3>
                    <p class="mt-1 text-xs text-slate-500">Choose a person first. Their linked church is attached automatically.</p>
                </div>
                <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>
        </div>

        <form
            method="POST"
            action="{{ route('activities.store') }}"
            hx-post="{{ route('activities.store') }}"
            hx-target="#record-drawer"
            hx-swap="innerHTML"
            class="flex min-h-0 flex-1 flex-col"
        >
            @csrf
            <input type="hidden" name="activity_form_context" value="record_drawer">

            <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-5 pt-3">
                <div class="space-y-5">
                    <div>
                        <x-person-search-select
                            name="person_id"
                            label="Person"
                            :selected="old('person_id', $selectedPersonId)"
                            :allow-empty="false"
                            :required="true"
                            :search-on-focus="false"
                            :autofocus="true"
                            :min-chars="2"
                            :error-messages="$errors->get('person_id')"
                            context-church="home"
                            :show-selected-details="true"
                        />
                    </div>

                    <div>
                        <label for="activity-drawer-title" class="flex items-center gap-1 text-sm font-semibold text-slate-700">
                            Activity title
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>
                        <input id="activity-drawer-title" name="title" type="text" value="{{ old('title', $activity->title) }}" class="crm-input" required placeholder="What happened?">
                        <x-input-error :messages="$errors->get('title')" class="mt-2" />
                    </div>

                    <x-activity-type-picker label="Type" :types="$types" :grouped-types="$groupedTypes" :selected="$selectedType" required />

                    <x-activity-date-time name="occurred_at" label="Activity Date/Time" :value="$initialOccurredAt" required />

                    <div>
                        <label for="activity-drawer-body" class="text-sm font-semibold text-slate-700">Notes</label>
                        <x-markdown-editor id="activity-drawer-body" name="body" :value="old('body', $activity->body)" :rows="4" placeholder="Write activity notes..." />
                        <x-input-error :messages="$errors->get('body')" class="mt-2" />
                    </div>
                </div>
            </div>

            <div class="sticky bottom-0 flex items-center justify-end gap-2 border-t border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
                <button type="button" onclick="window.crmDrawers?.closeRecordDrawer()" class="crm-button-secondary">Cancel</button>
                <button type="submit" class="crm-button-primary gap-2">
                    <x-lucide-plus class="h-4 w-4" /> Create activity
                </button>
            </div>
        </form>
    </div>
</aside>
