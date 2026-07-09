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

        <form method="POST" action="{{ route('events.attendances.store', $eventYear) }}" hx-post="{{ route('events.attendances.store', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="flex-1 overflow-y-auto p-5">
            @csrf
            <p class="text-sm text-slate-600">Use for one-off attendees not being added with a church group.</p>

            <div class="mt-5 space-y-5">
                <x-person-search-select name="person_id" label="Person" :selected="old('person_id')" empty-option="No person selected" />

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

            <button type="submit" class="crm-button-primary mt-5">Add attendance</button>
        </form>
    </div>
</aside>
