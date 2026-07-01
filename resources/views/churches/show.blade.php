<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $church->display_name }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ collect([$church->address_city, $church->address_state])->filter()->join(', ') ?: 'Church record' }}</p>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('churches.edit', $church) }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Edit</a>
                <form method="POST" action="{{ route('churches.destroy', $church) }}" onsubmit="return confirm('Delete this church?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary bg-white/10 text-white hover:bg-red-500/80">Delete</button>
                </form>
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
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->pastor ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Phone</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->phone ?: 'N/A' }}</p>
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
                            <a href="{{ $church->website }}" target="_blank" class="font-semibold text-sky-700">{{ $church->website }}</a>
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
                    <h3 class="text-xl font-semibold text-slate-950">Home Church People</h3>
                    <p class="mt-1 text-sm text-slate-500">All people whose Home Church is this church.</p>
                </div>
                <a href="{{ route('people.create') }}" class="text-sm font-semibold text-sky-700">Add person</a>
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
    </div>
</x-app-layout>
