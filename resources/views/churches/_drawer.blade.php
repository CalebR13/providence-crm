@php
    $fullAddress = collect([
        $church->address_street,
        collect([$church->address_city, $church->address_state, $church->address_zip])->filter()->join(', '),
    ])->filter()->join("\n");
    $location = collect([$church->address_city, $church->address_state])->filter()->join(', ');
    $timelineItems = collect($timelineItems ?? []);
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl" data-drawer-key="churches:{{ $church->id }}">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Church</p>
                <h3 class="truncate text-xl font-semibold text-slate-950">{{ $church->display_name }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ $church->seniorPastor ? 'Pastor '.$church->seniorPastor->full_name : ($church->pastor ? 'Unlinked pastor: '.$church->pastor : ($location ?: 'Church record')) }}</p>
            </div>
            <div class="flex shrink-0 items-center gap-1.5">
                <a href="{{ route('churches.show', $church) }}" class="crm-drawer-icon-button" aria-label="Open full record" title="Full record">
                    <x-lucide-external-link class="h-4 w-4" />
                </a>
                <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            @can(App\Support\PermissionCatalog::CHURCHES_EDIT)<a href="{{ route('churches.edit', $church) }}" hx-get="{{ route('churches.drawer.edit', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary">Edit</a>@endcan
        </div>
    </div>

    <div class="space-y-5 p-5 text-sm text-slate-700">
        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="crm-muted">Pastor</p>
                    @if ($church->seniorPastor)
                        <a href="{{ route('people.show', $church->seniorPastor) }}" hx-get="{{ route('people.drawer', $church->seniorPastor) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $church->seniorPastor->id }}" class="mt-1 block font-semibold text-sky-700 hover:text-sky-800">{{ $church->seniorPastor->full_name }}</a>
                    @elseif ($church->pastor)
                        <p class="mt-1 font-semibold text-amber-700">Unlinked: {{ $church->pastor }}</p>
                    @else
                        <p class="mt-1 font-semibold text-slate-500">N/A</p>
                    @endif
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
                    <p class="mt-1 font-semibold text-slate-950">
                        @if ($church->formatted_phone)
                            <a href="tel:{{ $church->phone }}" class="text-sky-700 hover:text-sky-800">{{ $church->formatted_phone }}</a>
                            <span class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Church</span>
                        @else
                            No phone
                        @endif
                    </p>
                </div>
                <div class="sm:col-span-2">
                    <p class="crm-muted">Website</p>
                    <p class="mt-1 font-semibold text-slate-950">
                        @if ($church->website)
                            <a href="{{ $church->website }}" target="_blank" class="text-sky-700">{{ preg_replace('/^https?:\/\//i', '', $church->website) }}</a>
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
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">People</p>
                    <p class="mt-1 text-xs text-slate-500">People whose church is this church.</p>
                </div>
                <span class="crm-chip">{{ $church->home_people_count }}</span>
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
            @if ($church->home_people_count > 12)
                <p class="mt-3 text-xs font-semibold text-slate-500">{{ $church->home_people_count - 12 }} more on the full record.</p>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Timeline</p>
                    <p class="mt-1 text-xs text-slate-500">Recent church notes, activity, events, and affiliations.</p>
                </div>
                @if ($timelineItems->count() > 1)
                    <span class="crm-chip">{{ $timelineItems->count() }}</span>
                @endif
            </div>
            <div class="mt-4 space-y-2">
                @forelse ($timelineItems as $item)
                    <article class="rounded-xl border border-slate-100 bg-slate-50 px-3 py-2">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-950">{{ $item['label'] }}</p>
                                @if ($item['body'])
                                    <x-markdown-render :content="$item['body']" :format="$item['format'] ?? 'plain'" class="mt-1 text-xs leading-5 text-slate-600 [&_p]:my-0" />
                                @endif
                            </div>
                            <p class="shrink-0 text-xs text-slate-400">{{ $item['occurred_at_display'] ?? 'Undated' }}</p>
                        </div>
                    </article>
                @empty
                    <p class="text-sm text-slate-500">No church timeline records yet.</p>
                @endforelse
            </div>
        </section>

    </div>
</aside>
