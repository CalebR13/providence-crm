<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-3xl font-semibold text-white">People</h2>
                <p class="mt-2 text-sm text-slate-300">Track contacts, Providence relationship history, and recruiting status in one directory.</p>
            </div>
            <a href="{{ route('people.create') }}" class="crm-button-primary">Add person</a>
        </div>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="overflow-hidden rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Roles</th>
                            <th class="px-4 py-3 font-semibold">Relationship</th>
                            <th class="px-4 py-3 font-semibold">Home Church</th>
                            <th class="px-4 py-3 font-semibold">Recruiting</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($people as $person)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950">{{ $person->full_name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ collect($person->roles)->join(', ') ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ str($person->relationship_status)->replace('_', ' ')->title() }}</td>
                                <td class="px-4 py-4 text-slate-600">
                                    @if ($person->homeChurch)
                                        <p>{{ $person->homeChurch->name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ collect([$person->homeChurch->pastor ? 'Pastor '.$person->homeChurch->pastor : null, collect([$person->homeChurch->city, $person->homeChurch->state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                                    @else
                                        Unassigned
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->interest_level ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-right"><a href="{{ route('people.show', $person) }}" class="font-semibold text-sky-700">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-slate-500">No people records yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $people->links() }}</div>
        </div>
    </div>
</x-app-layout>
