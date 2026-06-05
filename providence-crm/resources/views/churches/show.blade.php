<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $church->name }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ $church->denomination ?: 'Denomination not set' }}</p>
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

    <div class="crm-shell space-y-8">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="crm-muted">Pastor</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->pastor ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Location</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ collect([$church->city, $church->state])->filter()->join(', ') ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Phone</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->phone ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Email</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->email ?: 'N/A' }}</p>
                </div>
            </div>

            <div class="mt-8 grid gap-6 lg:grid-cols-2">
                <div>
                    <p class="crm-muted">Website</p>
                    <p class="mt-2 text-slate-700">
                        @if ($church->website)
                            <a href="{{ $church->website }}" target="_blank" class="font-semibold text-sky-700">{{ $church->website }}</a>
                        @else
                            N/A
                        @endif
                    </p>
                </div>
                <div>
                    <p class="crm-muted">Notes</p>
                    <p class="mt-2 whitespace-pre-line text-slate-700">{{ $church->notes ?: 'No notes yet.' }}</p>
                </div>
            </div>
        </div>

        <div class="grid gap-8 xl:grid-cols-2">
            <section class="crm-panel p-6 sm:p-8">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-semibold text-slate-950">Connected people</h3>
                    <a href="{{ route('people.create') }}" class="text-sm font-semibold text-sky-700">Add person</a>
                </div>
                <div class="mt-5 space-y-4">
                    @forelse ($church->people as $person)
                        <div class="rounded-2xl border border-slate-200 px-4 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-slate-950">{{ $person->full_name }}</p>
                                    <p class="mt-1 text-sm text-slate-500">{{ collect($person->roles)->join(', ') ?: str($person->relationship_status)->replace('_', ' ')->title() }}{{ $person->recruiting_status ? ' · '.str($person->recruiting_status)->replace('_', ' ')->title() : '' }}</p>
                                </div>
                                <a href="{{ route('people.show', $person) }}" class="text-sm font-semibold text-sky-700">View</a>
                            </div>
                        </div>
                    @empty
                        <p class="crm-muted">No people linked to this church yet.</p>
                    @endforelse
                </div>
            </section>

            <section class="crm-panel p-6 sm:p-8">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-semibold text-slate-950">Recent activities</h3>
                    <a href="{{ route('recruiting-activities.create') }}" class="text-sm font-semibold text-sky-700">Log activity</a>
                </div>
                <div class="mt-5 space-y-4">
                    @forelse ($church->recruitingActivities as $activity)
                        <div class="rounded-2xl border border-slate-200 px-4 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-slate-950">{{ $activity->name }}</p>
                                    <p class="mt-1 text-sm text-slate-500">{{ $activity->type }} · {{ $activity->date->format('M j, Y') }}</p>
                                </div>
                                <a href="{{ route('recruiting-activities.show', $activity) }}" class="text-sm font-semibold text-sky-700">View</a>
                            </div>
                        </div>
                    @empty
                        <p class="crm-muted">No activities linked to this church yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
