<div class="absolute right-0 z-30 mt-2 w-[28rem] max-w-[calc(100vw-2rem)] rounded-2xl border border-slate-200 bg-white p-3 text-left shadow-xl shadow-slate-950/10" data-attendance-add-people-popover>
    <form method="POST" action="{{ route('events.attendances.bulk-store', $eventYear) }}" hx-post="{{ route('events.attendances.bulk-store', $eventYear) }}" hx-target="#event-attendance-section" hx-swap="outerHTML">
        @csrf
        <input type="hidden" name="church_id" value="{{ $church->id }}">
        <input type="hidden" name="status" value="attended">

        <div class="flex items-center justify-between gap-3">
            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Add people</p>
            <div class="flex gap-2 text-xs font-semibold">
                <button type="button" class="text-sky-700" onclick="this.closest('form').querySelectorAll('[data-inline-person-checkbox]').forEach((box) => box.checked = true)">Select all</button>
                <button type="button" class="text-slate-600" onclick="this.closest('form').querySelectorAll('[data-inline-person-checkbox]').forEach((box) => box.checked = false)">Clear</button>
            </div>
        </div>

        <div class="mt-2 max-h-56 overflow-y-auto rounded-lg border border-slate-200 bg-white">
            @if ($people->isNotEmpty())
                <div class="grid grid-cols-[1.25rem_minmax(0,1fr)_2.5rem_3.25rem] items-center gap-2 border-b border-slate-100 bg-slate-50 px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">
                    <span></span>
                    <span>Name</span>
                    <span>Age</span>
                    <span>Grade</span>
                </div>
            @endif

            @forelse ($people as $person)
                <label class="grid grid-cols-[1.25rem_minmax(0,1fr)_2.5rem_3.25rem] items-center gap-2 border-b border-slate-100 px-3 py-1.5 text-sm text-slate-700 last:border-b-0 hover:bg-sky-50">
                    <input type="checkbox" name="person_ids[]" value="{{ $person->id }}" class="rounded border-slate-300 text-sky-600" data-inline-person-checkbox>
                    <span class="truncate font-medium" title="{{ $person->last_name }}, {{ $person->first_name }}">{{ $person->last_name }}, {{ $person->first_name }}</span>
                    <span class="text-slate-500">{{ $person->age ?? 'N/A' }}</span>
                    <span class="text-slate-500">{{ $person->recruitingProfile?->grade ?? 'N/A' }}</span>
                </label>
            @empty
                <p class="px-3 py-3 text-sm text-slate-500">No more people from this church are available to add.</p>
            @endforelse
        </div>

        @if ($people->isNotEmpty())
            <button type="submit" class="crm-button-secondary mt-3">Add selected people</button>
        @endif
    </form>
</div>
