@if ($selectedAttendanceChurch)
    <form method="POST" action="{{ route('events.attendances.bulk-store', $eventYear) }}" hx-post="{{ route('events.attendances.bulk-store', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="space-y-5">
        @csrf
        <input type="hidden" name="church_id" value="{{ $selectedAttendanceChurch->id }}">

        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
            <label class="flex items-start gap-3 text-sm text-slate-700">
                <input type="checkbox" name="include_church" value="1" class="mt-1 rounded border-slate-300 text-sky-600" @checked(old('include_church', $selectedChurchAlreadyRecorded || $selectedChurchPersonIds === []))>
                <span>
                    <span class="font-semibold text-slate-950">Mark {{ $selectedAttendanceChurch->display_name }} as officially represented</span>
                    <span class="mt-1 block text-xs text-slate-500">This records church-level attendance separately from individual attendees.</span>
                    <span class="mt-1 block text-xs font-semibold text-emerald-700" @if (! $selectedChurchAlreadyRecorded) hidden @endif>Already recorded for this occurrence.</span>
                </span>
            </label>
        </div>

        <div x-data="{ personFilter: '' }">
            <div class="flex items-center justify-between gap-3">
                <p class="text-sm font-semibold text-slate-950">People at this church</p>
                <div class="flex gap-2 text-xs font-semibold">
                    <button type="button" class="text-sky-700" onclick="this.closest('form').querySelectorAll('[data-person-checkbox]').forEach((box) => box.checked = true)">Select all</button>
                    <button type="button" class="text-slate-600" onclick="this.closest('form').querySelectorAll('[data-person-checkbox]').forEach((box) => box.checked = false)">Clear</button>
                </div>
            </div>

            @if ($churchPeople->isNotEmpty())
                <div class="mt-3">
                    <input
                        type="search"
                        x-model.debounce.100ms="personFilter"
                        class="crm-input-dense"
                        placeholder="Filter people by name..."
                        autocomplete="off"
                    >
                </div>
            @endif

            <div class="mt-3 max-h-96 overflow-y-auto rounded-2xl border border-slate-200 bg-white">
                @forelse ($churchPeople as $person)
                    @php
                        $searchName = str(collect([
                            $person->first_name.' '.$person->last_name,
                            $person->last_name.', '.$person->first_name,
                            $person->maiden_name,
                            $person->maiden_name ? $person->first_name.' '.$person->maiden_name : null,
                            $person->maiden_name ? $person->maiden_name.', '.$person->first_name : null,
                        ])->filter()->join(' '))->lower();
                    @endphp
                    <label class="flex items-center gap-3 border-b border-slate-100 px-3 py-2 text-sm text-slate-700 last:border-b-0 hover:bg-sky-50" data-person-name="{{ $searchName }}" x-show="$el.dataset.personName.includes(personFilter.trim().toLowerCase())">
                        <input type="checkbox" name="person_ids[]" value="{{ $person->id }}" class="rounded border-slate-300 text-sky-600" data-person-checkbox @checked(in_array($person->id, $selectedChurchPersonIds, true))>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{ $person->last_name }}, {{ $person->first_name }}</span>
                            <span class="mt-0.5 block text-xs text-slate-500">Age {{ $person->age ?? 'N/A' }} | Grade {{ $person->recruitingProfile?->grade ?? 'N/A' }}</span>
                        </span>
                    </label>
                @empty
                    <p class="px-4 py-4 text-sm text-slate-500">No people are linked to this church.</p>
                @endforelse
            </div>
            <x-input-error :messages="$errors->get('person_ids')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="bulk_attendance_status" :value="'Status'" />
            <select id="bulk_attendance_status" name="status" class="crm-select" required>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(old('status', 'attended') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <x-input-label for="bulk_occurred_at" :value="'Occurred at'" />
            <input id="bulk_occurred_at" name="occurred_at" type="date" value="{{ old('occurred_at', \App\Support\LocalDateTime::storedDateInputValue($eventYear->starts_at)) }}" class="crm-input">
        </div>

        <button type="submit" class="crm-button-primary">Save church attendance</button>
    </form>
@else
    <div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">
        Search for a church above to load its group attendance form.
    </div>
@endif
