<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-3xl font-semibold text-white">Events</h2>
                <p class="mt-2 text-sm text-slate-300">Record conferences, camps, services, tour stops, and attendance.</p>
            </div>
            <a href="{{ route('events.create') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">New Event</a>
        </div>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <p class="mb-3 text-sm text-slate-500">{{ $events->total() === 0 ? '0 of 0 events' : number_format($events->firstItem()).'-'.number_format($events->lastItem()).' of '.number_format($events->total()).' events' }}</p>

            <div class="overflow-hidden rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Type</th>
                            <th class="px-4 py-3 font-semibold">Starts</th>
                            <th class="px-4 py-3 font-semibold">Location</th>
                            <th class="px-4 py-3 font-semibold">Attendance</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($events as $event)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950">{{ $event->name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ str($event->type)->replace('_', ' ')->title() }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ optional($event->starts_at)->format('M j, Y') ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $event->location ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $event->attendances_count }}</td>
                                <td class="px-4 py-4 text-right"><a href="{{ route('events.show', $event) }}" class="font-semibold text-sky-700">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-slate-500">No events recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $events->links() }}</div>
        </div>
    </div>
</x-app-layout>
