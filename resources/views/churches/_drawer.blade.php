@php
    $fullAddress = collect([
        $church->address_street,
        collect([$church->address_city, $church->address_state, $church->address_zip])->filter()->join(', '),
    ])->filter()->join("\n");
    $location = collect([$church->address_city, $church->address_state])->filter()->join(', ');
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl" data-drawer-key="churches:{{ $church->id }}">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Church</p>
                <h3 class="truncate text-xl font-semibold text-slate-950">{{ $church->display_name }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ $church->pastor ? 'Pastor '.$church->pastor : ($location ?: 'Church record') }}</p>
            </div>
            <button type="button" class="crm-toolbar-button" onclick="window.crmDrawers?.closeRecordDrawer()">Esc</button>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('churches.edit', $church) }}" hx-get="{{ route('churches.drawer.edit', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary">Edit</a>
            <a href="{{ route('churches.show', $church) }}" class="crm-button-secondary">Open full record</a>
        </div>
    </div>

    <div class="space-y-5 p-5 text-sm text-slate-700">
        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="crm-muted">Pastor</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ $church->pastor ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Christian School</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ $church->has_christian_school ? 'Yes' : 'No' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Email</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ $church->email ?: 'No email' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Phone</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ $church->phone ?: 'No phone' }}</p>
                </div>
                <div class="sm:col-span-2">
                    <p class="crm-muted">Website</p>
                    <p class="mt-1 font-semibold text-slate-950">
                        @if ($church->website)
                            <a href="{{ $church->website }}" target="_blank" class="text-sky-700">{{ $church->website }}</a>
                        @else
                            N/A
                        @endif
                    </p>
                </div>
                <div class="sm:col-span-2">
                    <p class="crm-muted">Address</p>
                    <p class="mt-1 whitespace-pre-line font-semibold text-slate-950">{{ $fullAddress ?: 'N/A' }}</p>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Home Church People</p>
                    <p class="mt-1 text-xs text-slate-500">People whose home church is this church.</p>
                </div>
                <span class="crm-chip">{{ $church->homePeople->count() }}</span>
            </div>
            <div class="mt-4 divide-y divide-slate-100">
                @forelse ($church->homePeople->take(12) as $person)
                    <div class="flex items-center justify-between gap-4 py-2 first:pt-0 last:pb-0">
                        <div class="min-w-0">
                            <a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', $person) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="truncate font-semibold text-sky-700">{{ $person->full_name }}</a>
                            <p class="truncate text-xs text-slate-500">{{ collect($person->roles)->join(', ') ?: 'No roles assigned' }}</p>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No people currently linked to this church.</p>
                @endforelse
            </div>
            @if ($church->homePeople->count() > 12)
                <p class="mt-3 text-xs font-semibold text-slate-500">{{ $church->homePeople->count() - 12 }} more on the full record.</p>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Recruited People</p>
                    <p class="mt-1 text-xs text-slate-500">Prospects or students recruited from this church.</p>
                </div>
                <span class="crm-chip">{{ $church->recruitedPeople->count() }}</span>
            </div>
            <div class="mt-4 divide-y divide-slate-100">
                @forelse ($church->recruitedPeople->take(12) as $person)
                    <div class="flex items-center justify-between gap-4 py-2 first:pt-0 last:pb-0">
                        <div class="min-w-0">
                            <a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', $person) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="truncate font-semibold text-sky-700">{{ $person->full_name }}</a>
                            <p class="truncate text-xs text-slate-500">{{ $person->effectiveInterestLevel() ?: collect($person->roles)->join(', ') ?: 'No status' }}</p>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No recruited people currently linked to this church.</p>
                @endforelse
            </div>
            @if ($church->recruitedPeople->count() > 12)
                <p class="mt-3 text-xs font-semibold text-slate-500">{{ $church->recruitedPeople->count() - 12 }} more on the full record.</p>
            @endif
        </section>
    </div>
</aside>
