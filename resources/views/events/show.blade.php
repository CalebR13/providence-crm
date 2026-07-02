<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $eventYear->display_name }}</h2>
                <p class="mt-2 text-sm text-slate-300">
                    {{ $eventYear->event->name }} · {{ $eventYear->year }}
                    @if ($eventYear->event->target_audience)
                        · {{ str($eventYear->event->target_audience)->replace('_', ' ')->title() }}
                    @endif
                </p>
            </div>
            <div class="flex gap-3">
                <form method="POST" action="{{ route('events.destroy', $eventYear) }}" onsubmit="return confirm('Delete this event occurrence?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary bg-white/10 text-white hover:bg-red-500/80">Delete</button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="crm-shell space-y-6 px-4 py-5 sm:px-6 lg:px-8">
        <div class="crm-panel p-4 sm:p-5">
            <x-flash-message />

            <div class="flex flex-col gap-3 border-b border-slate-200 pb-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Event Details</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $eventYear->display_name }}</h3>
                </div>
                <a href="{{ route('events.drawer.edit', $eventYear) }}" hx-get="{{ route('events.drawer.edit', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary gap-2 self-start sm:self-auto">
                    <x-lucide-pencil class="h-4 w-4" />
                    <span>Edit details</span>
                </a>
            </div>

            <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
                <div class="grid grid-cols-[7rem_minmax(0,1fr)] items-center gap-3">
                    <dt class="text-slate-500">Base Event</dt>
                    <dd class="font-semibold text-slate-950">{{ $eventYear->event->name }}</dd>
                </div>
                <div class="grid grid-cols-[7rem_minmax(0,1fr)] items-center gap-3">
                    <dt class="text-slate-500">Year</dt>
                    <dd class="font-semibold text-slate-950">{{ $eventYear->year }}</dd>
                </div>
                <div class="grid grid-cols-[7rem_minmax(0,1fr)] items-center gap-3">
                    <dt class="text-slate-500">Status</dt>
                    <dd class="font-semibold text-slate-950">{{ str($eventYear->status)->replace('_', ' ')->title() }}</dd>
                </div>
                <div class="grid grid-cols-[7rem_minmax(0,1fr)] items-center gap-3">
                    <dt class="text-slate-500">Audience</dt>
                    <dd class="font-semibold text-slate-950">{{ $eventYear->event->target_audience ? str($eventYear->event->target_audience)->replace('_', ' ')->title() : 'N/A' }}</dd>
                </div>
                <div class="grid grid-cols-[7rem_minmax(0,1fr)] items-center gap-3">
                    <dt class="text-slate-500">Starts</dt>
                    <dd class="font-semibold text-slate-950">{{ optional($eventYear->starts_at)->format('M j, Y') ?: 'N/A' }}</dd>
                </div>
                <div class="grid grid-cols-[7rem_minmax(0,1fr)] items-center gap-3">
                    <dt class="text-slate-500">Ends</dt>
                    <dd class="font-semibold text-slate-950">{{ optional($eventYear->ends_at)->format('M j, Y') ?: 'N/A' }}</dd>
                </div>
                <div class="grid grid-cols-[7rem_minmax(0,1fr)] items-center gap-3">
                    <dt class="text-slate-500">Location</dt>
                    <dd class="font-semibold text-slate-950">{{ $eventYear->location ?: $eventYear->event->default_location ?: 'N/A' }}</dd>
                </div>
                <div class="grid grid-cols-[7rem_minmax(0,1fr)] items-center gap-3">
                    <dt class="text-slate-500">Attendance</dt>
                    <dd class="font-semibold text-slate-950">{{ $eventYear->attendances->count() }}</dd>
                </div>
            </div>
        </div>

        @include('events._attendance-section')
    </div>
</x-app-layout>
