<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-3xl font-semibold text-white">Recruiting activities</h2>
                <p class="mt-2 text-sm text-slate-300">Capture visits, presentations, info sessions, and events.</p>
            </div>
            <x-new-record-button :href="route('recruiting-activities.create')" type="activity" />
        </div>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <p class="mb-3 text-sm text-slate-500">{{ $activities->total() === 0 ? '0 of 0 activities' : number_format($activities->firstItem()).'-'.number_format($activities->lastItem()).' of '.number_format($activities->total()).' activities' }}</p>

            <div class="overflow-hidden rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Type</th>
                            <th class="px-4 py-3 font-semibold">Date</th>
                            <th class="px-4 py-3 font-semibold">Church</th>
                            <th class="px-4 py-3 font-semibold">Attendance</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($activities as $activity)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950">{{ $activity->name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $activity->type }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $activity->date->format('M j, Y') }}</td>
                                <td class="px-4 py-4 text-slate-600">
                                    @if ($activity->church)
                                        <p title="{{ $activity->church->display_name }}">{{ $activity->church->shortened_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ collect([$activity->church->pastor ? 'Pastor '.$activity->church->pastor : null, collect([$activity->church->address_city, $activity->church->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                                    @else
                                        Unassigned
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">{{ $activity->attendee_count ?? 'N/A' }}</td>
                                <td class="px-4 py-4 text-right"><a href="{{ route('recruiting-activities.show', $activity) }}" class="font-semibold text-sky-700">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-slate-500">No recruiting activities recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $activities->links() }}</div>
        </div>
    </div>
</x-app-layout>
