<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Broadcasts</h2>
            <p class="mt-2 text-sm text-slate-300">Bulk email to people in Bridge.</p>
        </div>
    </x-slot>

    <div class="crm-shell space-y-4">
        @include('broadcasts._tabs', ['active' => 'broadcasts'])

        <x-flash-message />

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Broadcasts</p>
                <h3 class="mt-2 text-xl font-semibold text-slate-950">Email broadcasts</h3>
                <p class="mt-1 max-w-2xl text-sm text-slate-500">
                    Start a broadcast from a list: select people, then choose <span class="font-semibold text-slate-700">Actions → Send email</span>.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Broadcast</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3">Created by</th>
                            <th class="px-6 py-3">Audience</th>
                            <th class="px-6 py-3 text-right">Recipients</th>
                            <th class="px-6 py-3 text-right">Sent</th>
                            <th class="px-6 py-3 text-right">Failed</th>
                            <th class="px-6 py-3 text-right">Skipped</th>
                            <th class="px-6 py-3 text-right">Unsubscribed</th>
                            <th class="px-6 py-3">Sent date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($broadcasts as $broadcast)
                            <tr class="hover:bg-slate-50">
                                <td class="max-w-sm px-6 py-4">
                                    <a href="{{ $broadcast->isDraft() ? route('broadcasts.edit', $broadcast) : route('broadcasts.show', $broadcast) }}" class="font-semibold text-slate-900 hover:text-sky-700">{{ $broadcast->name }}</a>
                                    <span class="block truncate text-xs text-slate-500">{{ $broadcast->subject ?: 'No subject yet' }}</span>
                                </td>
                                <td class="px-6 py-4">@include('broadcasts._broadcast-status', ['broadcast' => $broadcast])</td>
                                <td class="px-6 py-4 text-slate-600">{{ $broadcast->creator?->name ?? '—' }}</td>
                                <td class="px-6 py-4 text-slate-600">{{ $broadcast->sourceLabel() }}</td>
                                <td class="px-6 py-4 text-right tabular-nums text-slate-600">{{ number_format($broadcast->recipient_count) }}</td>
                                @if ($broadcast->isDraft())
                                    <td colspan="4" class="px-6 py-4 text-right text-xs text-slate-400">Not sent yet</td>
                                @else
                                    <td class="px-6 py-4 text-right tabular-nums text-slate-600">{{ number_format($broadcast->sent_count) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums {{ $broadcast->failed_count > 0 ? 'font-semibold text-rose-700' : 'text-slate-600' }}">{{ number_format($broadcast->failed_count) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-slate-600">{{ number_format($broadcast->skipped_count) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-slate-600">{{ number_format($broadcast->unsubscribed_count) }}</td>
                                @endif
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                                    @if ($broadcast->queued_at)
                                        <span title="{{ $broadcast->queued_at->toDayDateTimeString() }}">{{ $broadcast->queued_at->format('M j, Y') }}</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="px-6 py-10 text-center text-slate-500">
                                    <x-lucide-send class="mx-auto h-6 w-6 text-slate-300" />
                                    <p class="mt-3 font-semibold text-slate-700">No broadcasts yet.</p>
                                    <p class="mx-auto mt-1 max-w-md">
                                        To start one, open People or a Segment list, select the people to email, then choose
                                        <span class="font-semibold text-slate-700">Actions → Send email</span>.
                                    </p>
                                    <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                                        <a href="{{ route('people.index') }}" class="crm-button-secondary gap-2">
                                            <x-lucide-users class="h-4 w-4" />
                                            People
                                        </a>
                                        @if ($canViewRecruiting)
                                            <a href="{{ route('recruiting.index') }}" class="crm-button-secondary gap-2">
                                                <x-lucide-list class="h-4 w-4" />
                                                Recruiting
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($broadcasts->hasPages())
                <div class="border-t border-slate-200 px-6 py-4">
                    {{ $broadcasts->links() }}
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
