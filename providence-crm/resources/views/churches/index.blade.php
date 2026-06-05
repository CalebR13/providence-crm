<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-3xl font-semibold text-white">Churches</h2>
                <p class="mt-2 text-sm text-slate-300">Manage partner churches and key relationship details.</p>
            </div>
            <a href="{{ route('churches.create') }}" class="crm-button-primary">Add church</a>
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
                            <th class="px-4 py-3 font-semibold">Pastor</th>
                            <th class="px-4 py-3 font-semibold">Location</th>
                            <th class="px-4 py-3 font-semibold">Contact</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($churches as $church)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950">{{ $church->name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $church->pastor ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ collect([$church->city, $church->state])->filter()->join(', ') ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $church->email ?: ($church->phone ?: 'N/A') }}</td>
                                <td class="px-4 py-4 text-right"><a href="{{ route('churches.show', $church) }}" class="font-semibold text-sky-700">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-slate-500">No churches added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $churches->links() }}</div>
        </div>
    </div>
</x-app-layout>
