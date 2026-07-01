<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $activity->name }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ $activity->type }} · {{ $activity->date->format('M j, Y') }}</p>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('recruiting-activities.edit', $activity) }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Edit</a>
                <form method="POST" action="{{ route('recruiting-activities.destroy', $activity) }}" onsubmit="return confirm('Delete this recruiting activity?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary bg-white/10 text-white hover:bg-red-500/80">Delete</button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="crm-muted">Church connection</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $activity->church?->display_name ?? 'Unassigned' }}</p>
                    @if ($activity->church)
                        <p class="mt-1 text-xs text-slate-500">{{ collect([$activity->church->pastor ? 'Pastor '.$activity->church->pastor : null, collect([$activity->church->address_city, $activity->church->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                    @endif
                </div>
                <div>
                    <p class="crm-muted">Location</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $activity->location ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Attendee count</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $activity->attendee_count ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Recorded on</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $activity->created_at->format('M j, Y') }}</p>
                </div>
            </div>

            <div class="mt-8">
                <p class="crm-muted">Notes</p>
                <p class="mt-2 whitespace-pre-line text-slate-700">{{ $activity->notes ?: 'No notes yet.' }}</p>
            </div>
        </div>
    </div>
</x-app-layout>
