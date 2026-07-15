<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $title }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ $churches->total() === 0 ? '0 of 0 affected records' : number_format($churches->firstItem()).'-'.number_format($churches->lastItem()).' of '.number_format($churches->total()).' affected records' }}</p>
            </div>
            <a href="{{ route('admin.data-quality.index') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Back to duplicates</a>
        </div>
    </x-slot>

    <div class="crm-shell space-y-3">
        @include('admin.data-quality._tabs', ['tabs' => $tabs])

        <div class="crm-panel p-6 sm:p-8">
            <div class="overflow-hidden rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Pastor</th>
                            <th class="px-4 py-3 font-semibold">Location</th>
                            <th class="px-4 py-3 font-semibold">People</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($churches as $church)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950" title="{{ $church->display_name }}">{{ $church->shortened_name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $church->seniorPastor?->full_name ?: ($church->pastor ? 'Unlinked: '.$church->pastor : 'N/A') }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ collect([$church->address_city, $church->address_state])->filter()->join(', ') ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $church->home_people_count }}</td>
                                <td class="px-4 py-4 text-right"><a href="{{ route('churches.show', $church) }}" class="font-semibold text-sky-700">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-slate-500">No matching records.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $churches->links() }}</div>
        </div>
    </div>
</x-app-layout>
