<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $title }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ $people->total() === 0 ? '0 of 0 affected records' : number_format($people->firstItem()).'-'.number_format($people->lastItem()).' of '.number_format($people->total()).' affected records' }}</p>
            </div>
            <a href="{{ route('admin.data-quality.index') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Back to report</a>
        </div>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <div class="overflow-hidden rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Roles</th>
                            <th class="px-4 py-3 font-semibold">Email</th>
                            <th class="px-4 py-3 font-semibold">Phone</th>
                            <th class="px-4 py-3 font-semibold">Recruited Church</th>
                            <th class="px-4 py-3 font-semibold">HS Grad Year</th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($people as $person)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950">{{ $person->full_name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ collect($person->roles)->join(', ') ?: 'None' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->email ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->formatted_phone ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">
                                    @if ($person->recruitedChurch)
                                        <p title="{{ $person->recruitedChurch->display_name }}">{{ $person->recruitedChurch->shortened_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ collect([$person->recruitedChurch->pastor ? 'Pastor '.$person->recruitedChurch->pastor : null, collect([$person->recruitedChurch->address_city, $person->recruitedChurch->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                                    @else
                                        Unassigned
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->effectiveHsGradYear() ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->effectiveInterestLevel() ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-right"><a href="{{ route('people.show', $person) }}" class="font-semibold text-sky-700">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-6 text-center text-slate-500">No matching records.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $people->links() }}</div>
        </div>
    </div>
</x-app-layout>
