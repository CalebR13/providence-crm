<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>

<aside class="crm-drawer max-w-xl">
    <div class="flex h-full flex-col">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Attendance</p>
                <h3 class="text-lg font-semibold text-slate-950">Add Person</h3>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <form method="POST" action="{{ route('events.attendances.store', $eventYear) }}" hx-post="{{ route('events.attendances.store', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML" x-data="campaignMemberPicker()" @search-select-multiple-selected="addPerson($event.detail)" class="flex-1 overflow-y-auto p-5">
            @csrf
            <p class="text-sm text-slate-600">Use for one-off attendees not being added with a church group.</p>

            <div class="mt-5 space-y-5">
                <div>
                    <x-person-search-select name="person_ids[]" label="People" :multiple="true" :required="true" :allow-empty="false" :min-chars="2" :autofocus="true" />
                    <template x-for="person in selectedPeople" :key="person.value">
                        <input type="hidden" name="person_ids[]" :value="person.value">
                    </template>

                    <div x-show="selectedPeople.length > 0" x-transition class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3" style="display: none;">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Selected people</p>
                            <span class="text-xs font-semibold text-slate-500" x-text="`${selectedPeople.length} selected`"></span>
                        </div>
                        <ul class="mt-2 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                            <template x-for="person in selectedPeople" :key="`selected-${person.value}`">
                                <li class="flex items-center justify-between gap-3 px-3 py-2.5 text-sm">
                                    <span class="min-w-0 truncate font-medium text-slate-800" x-text="person.label"></span>
                                    <button type="button" class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" @click="removePerson(person.value)" :aria-label="`Remove ${person.label}`">
                                        <x-lucide-x class="h-4 w-4" />
                                    </button>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>

                <div>
                    <x-input-label for="attendance_status" :value="'Status'" />
                    <select id="attendance_status" name="status" class="crm-select" required>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(old('status', 'attended') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('status')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="occurred_at" :value="'Occurred at'" />
                    <input id="occurred_at" name="occurred_at" type="date" value="{{ old('occurred_at', \App\Support\LocalDateTime::storedDateInputValue($eventYear->starts_at)) }}" class="crm-input">
                    <x-input-error :messages="$errors->get('occurred_at')" class="mt-2" />
                </div>
            </div>

            <button type="submit" class="crm-button-primary mt-5 disabled:cursor-not-allowed disabled:opacity-50" :disabled="selectedPeople.length === 0">Add attendance</button>
        </form>
    </div>
</aside>
