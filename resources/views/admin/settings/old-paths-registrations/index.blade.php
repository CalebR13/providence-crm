<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Settings</h2>
            <p class="mt-2 text-sm text-slate-300">Inspect retained Old Paths registration delivery state.</p>
        </div>
    </x-slot>

    <x-admin.settings.layout active="old-paths-registrations">
        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Old Paths</p>
                <h3 class="mt-2 text-xl font-semibold text-slate-950">Current registration projections</h3>
                <p class="mt-1 text-sm text-slate-500">Read-only integration state. Linked people are represented only by stable IDs.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-semibold">Aggregate</th>
                            <th class="px-6 py-3 font-semibold">Occurrence</th>
                            <th class="px-6 py-3 font-semibold">Revision</th>
                            <th class="px-6 py-3 font-semibold">Status</th>
                            <th class="px-6 py-3 font-semibold">Attending / named</th>
                            <th class="px-6 py-3 font-semibold">Linked</th>
                            <th class="px-6 py-3 font-semibold">Updated</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($projections as $projection)
                            <tr>
                                <td class="px-6 py-4 font-mono text-xs text-slate-700">{{ $projection->aggregate_id }}</td>
                                <td class="px-6 py-4 font-mono text-xs text-slate-700">{{ $projection->occurrence_public_uuid }}</td>
                                <td class="px-6 py-4 text-slate-700">{{ $projection->highest_applied_revision }}</td>
                                <td class="px-6 py-4 text-slate-700">{{ ucfirst($projection->status) }}</td>
                                <td class="px-6 py-4 text-slate-700">{{ $projection->counts['attending_total'] }} / {{ $projection->counts['member_total'] }}</td>
                                <td class="px-6 py-4 text-slate-700">
                                    <div>{{ $projection->linked_members_count }}</div>
                                    @if ($projection->linked_members_count)
                                        <details class="mt-1">
                                            <summary class="cursor-pointer text-xs text-sky-700">Stable IDs</summary>
                                            <div class="mt-2 space-y-1 font-mono text-xs text-slate-500">
                                                @foreach ($projection->linkedMembers->sortBy('member_id') as $member)
                                                    <div>{{ $member->member_id }} / {{ $member->person_public_uuid }}</div>
                                                @endforeach
                                            </div>
                                        </details>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-slate-500">{{ $projection->updated_at->format('M j, Y g:i A') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-6 py-8 text-center text-slate-500">No registration projections received.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <h3 class="text-xl font-semibold text-slate-950">Message receipts</h3>
                <p class="mt-1 text-sm text-slate-500">Immutable message identity, ordering result, gap evidence, and first request ID.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-semibold">Message</th>
                            <th class="px-6 py-3 font-semibold">Aggregate / revision</th>
                            <th class="px-6 py-3 font-semibold">Result</th>
                            <th class="px-6 py-3 font-semibold">Gap</th>
                            <th class="px-6 py-3 font-semibold">Request</th>
                            <th class="px-6 py-3 font-semibold">Received</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($receipts as $receipt)
                            <tr>
                                <td class="px-6 py-4 font-mono text-xs text-slate-700">{{ $receipt->message_id }}</td>
                                <td class="px-6 py-4 text-slate-700">
                                    <div class="font-mono text-xs">{{ $receipt->aggregate_id }}</div>
                                    <div class="mt-1">Revision {{ $receipt->aggregate_revision }}</div>
                                </td>
                                <td class="px-6 py-4 text-slate-700">
                                    <div>{{ str($receipt->processing_result)->headline() }}</div>
                                    <div class="mt-1 text-xs text-slate-500">{{ $receipt->attempts_count }} processing {{ Str::plural('attempt', $receipt->attempts_count) }}</div>
                                    @if ($receipt->failure_code)
                                        <div class="mt-1 font-mono text-xs text-slate-500">{{ $receipt->failure_code }} / {{ $receipt->retryable ? 'retryable' : 'terminal' }}</div>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-slate-700">{{ $receipt->gap_from_revision === null ? 'None' : $receipt->gap_from_revision.'-'.$receipt->gap_to_revision }}</td>
                                <td class="px-6 py-4 font-mono text-xs text-slate-500">{{ $receipt->first_request_id }}</td>
                                <td class="px-6 py-4 text-slate-500">{{ $receipt->created_at->format('M j, Y g:i A') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-6 py-8 text-center text-slate-500">No registration receipts recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </x-admin.settings.layout>
</x-app-layout>
