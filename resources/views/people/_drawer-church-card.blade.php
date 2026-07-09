@php
    $editing = $editing ?? false;
    $fieldId = 'person-field-church';
    $homeChurchLocation = $person->homeChurch ? collect([$person->homeChurch->address_city, $person->homeChurch->address_state])->filter()->join(', ') : null;
@endphp

<section id="{{ $fieldId }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
    @if ($editing)
        <form method="POST" action="{{ route('people.drawer.fields.update', [$person, 'church']) }}" hx-patch="{{ route('people.drawer.fields.update', [$person, 'church']) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="space-y-4">
            @csrf
            <div class="flex items-center gap-2">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-church class="h-4 w-4" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Change Church</p>
                    <p class="text-xs text-slate-500">Update this person's primary church connection.</p>
                </div>
            </div>

            <x-church-search-select
                name="home_church_id"
                label="Primary church"
                :selected="old('home_church_id', $person->home_church_id)"
                empty-option="Unknown / No Church"
                :dense="true"
                :search-on-focus="false"
                :show-label="false"
            />

            <div class="flex items-center justify-end gap-2">
                <button type="button" hx-get="{{ route('people.drawer', $person) }}" hx-select="#{{ $fieldId }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">Cancel</button>
                <button type="submit" class="rounded-lg bg-slate-950 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800">Save</button>
            </div>
        </form>
    @else
        <div class="flex items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-2">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-church class="h-4 w-4" /></span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Church</p>
                    <p class="text-xs text-slate-500">Primary church connection.</p>
                </div>
            </div>
            <button type="button" hx-get="{{ route('people.drawer.fields.edit', [$person, 'church']) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-400 transition hover:bg-slate-100 hover:text-sky-700 focus:bg-slate-100 focus:text-sky-700 focus:outline-none" aria-label="Change church">Change</button>
        </div>

        <div class="mt-4 rounded-xl bg-slate-50 px-4 py-3">
            @if ($person->homeChurch)
                <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="font-semibold text-sky-700 hover:text-sky-800">{{ $person->homeChurch->display_name }}</a>
                <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500">
                    @if ($person->homeChurch->pastor)
                        <p class="flex items-center gap-1.5"><x-lucide-user class="h-3.5 w-3.5" /> Pastor {{ $person->homeChurch->pastor }}</p>
                    @endif
                    @if ($homeChurchLocation)
                        <p class="flex items-center gap-1.5"><x-lucide-map-pin class="h-3.5 w-3.5" /> {{ $homeChurchLocation }}</p>
                    @endif
                </div>
            @else
                <p class="font-semibold text-slate-950">Unassigned</p>
                <p class="mt-1 text-xs text-slate-500">No church is linked to this person yet.</p>
            @endif
        </div>
    @endif
</section>
