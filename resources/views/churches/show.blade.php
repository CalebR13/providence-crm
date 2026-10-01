<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $church->display_name }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ collect([$church->address_city, $church->address_state])->filter()->join(', ') ?: 'Church record' }}</p>
            </div>
            <div class="flex gap-3">
                @can(App\Support\PermissionCatalog::CHURCHES_EDIT)
                    <a href="{{ route('churches.edit', $church) }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Edit</a>
                @endcan
                @can(App\Support\PermissionCatalog::CHURCHES_DELETE)
                <form method="POST" action="{{ route('churches.destroy', $church) }}" onsubmit="return confirm('Delete this church?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary bg-white/10 text-white hover:bg-red-500/80">Delete</button>
                </form>
                @endcan
            </div>
        </div>
    </x-slot>

    @php
        $fullAddress = collect([
            $church->address_street,
            collect([$church->address_city, $church->address_state, $church->address_zip])->filter()->join(', '),
        ])->filter()->join("\n");
    @endphp

    <div class="crm-shell space-y-8">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="crm-muted">Pastor</p>
                    @if ($church->seniorPastor)
                        <a href="{{ route('people.show', $church->seniorPastor) }}" hx-get="{{ route('people.drawer', $church->seniorPastor) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $church->seniorPastor->id }}" class="mt-2 block text-lg font-semibold text-sky-700 hover:text-sky-800">{{ $church->seniorPastor->full_name }}</a>
                    @elseif ($church->pastor)
                        <p class="mt-2 text-lg font-semibold text-amber-700">Unlinked: {{ $church->pastor }}</p>
                    @else
                        <p class="mt-2 text-lg font-semibold text-slate-500">N/A</p>
                    @endif
                </div>
                <div>
                    <p class="crm-muted">Phone</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">
                        @if ($church->formatted_phone)
                            <a href="tel:{{ $church->phone }}" class="text-sky-700 hover:text-sky-800">{{ $church->formatted_phone }}</a>
                            <span class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Church</span>
                        @else
                            N/A
                        @endif
                    </p>
                </div>
                <div>
                    <p class="crm-muted">Email</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->email ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Christian School</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->has_christian_school ? 'Yes' : 'No' }}</p>
                </div>
                <div class="md:col-span-2">
                    <p class="crm-muted">Website</p>
                    <p class="mt-2 text-slate-700">
                        @if ($church->website)
                            <a href="{{ $church->website }}" target="_blank" class="font-semibold text-sky-700">{{ preg_replace('/^https?:\/\//i', '', $church->website) }}</a>
                        @else
                            N/A
                        @endif
                    </p>
                </div>
                <div class="md:col-span-2 xl:col-span-4">
                    <p class="crm-muted">Address</p>
                    <p class="mt-2 whitespace-pre-line text-slate-700">{{ $fullAddress ?: 'N/A' }}</p>
                </div>
            </div>
        </div>

        <section class="crm-panel p-6 sm:p-8">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-xl font-semibold text-slate-950">People</h3>
                    <p class="mt-1 text-sm text-slate-500">All people whose church is this church.</p>
                </div>
                @can(App\Support\PermissionCatalog::PEOPLE_EDIT)<x-new-record-button :href="route('people.create')" variant="link" />@endcan
            </div>

            <div class="mt-6 space-y-4">
                @forelse ($church->homePeople as $person)
                    <div class="rounded-2xl border border-slate-200 px-4 py-4">
                        <div class="flex items-center justify-between gap-4">
                            <div>
                                <p class="font-semibold text-slate-950">{{ $person->full_name }}</p>
                                <p class="mt-1 text-sm text-slate-500">{{ collect($person->roles)->join(', ') ?: 'No roles assigned' }}</p>
                            </div>
                            <a href="{{ route('people.show', $person) }}" class="text-sm font-semibold text-sky-700">View</a>
                        </div>
                    </div>
                @empty
                    <p class="crm-muted">No people currently linked to this church.</p>
                @endforelse
            </div>
        </section>

        <section class="crm-panel p-6 sm:p-8">
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Timeline</p>

            <div class="mt-6 space-y-4">
                @forelse ($timelineItems as $item)
                    <article class="rounded-2xl border border-slate-200 bg-white px-5 py-4">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <p class="text-sm font-semibold text-slate-950">{{ $item['label'] }}</p>
                                @if ($item['meta'])
                                    <p class="mt-1 text-xs font-medium uppercase tracking-[0.14em] text-slate-400">{{ $item['meta'] }}</p>
                                @endif
                            </div>
                            <p class="text-sm text-slate-500">{{ $item['occurred_at_display'] ?? 'Undated' }}</p>
                        </div>
                        @if ($item['body'])
                            <x-markdown-render :content="$item['body']" :format="$item['format'] ?? 'markdown'" class="mt-3 text-sm leading-6 text-slate-700" />
                        @endif
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-slate-300 px-5 py-8 text-center text-sm text-slate-500">
                        No church timeline records have been recorded yet.
                    </div>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>
