<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Broadcasts</h2>
            <p class="mt-2 text-sm text-slate-300">Bulk email to people in Bridge.</p>
        </div>
    </x-slot>

    @php
        $isDraft = $broadcast->isDraft();
        $backUrl = $isDraft ? route('broadcasts.edit', $broadcast) : route('broadcasts.show', $broadcast);
        $filterUrl = fn (array $query = []) => route('broadcasts.recipients', [$broadcast, ...$query]);
        $chipClass = fn (bool $active) => 'crm-chip h-9 border transition hover:border-sky-300 hover:bg-sky-50 '.($active ? 'border-sky-200 bg-sky-50 text-sky-700' : '');
        $hasFilter = $filters['status'] !== '' || $filters['reason'] !== '' || $filters['unknown'];
        $reasonLabel = fn (?string $reason) => $reason ? (\App\Models\EmailBroadcastRecipient::SKIP_REASON_LABELS[$reason] ?? str($reason)->headline()->toString()) : null;
    @endphp

    <div class="crm-shell space-y-4">
        @include('broadcasts._tabs', ['active' => 'broadcasts'])

        <a href="{{ $backUrl }}" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-slate-950">
            <x-lucide-arrow-left class="h-4 w-4" />
            Back to {{ $broadcast->name }}
        </a>

        <section class="crm-panel overflow-hidden">
            <div class="flex flex-col gap-4 border-b border-slate-200 px-6 py-5">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Recipients</p>
                    <h3 class="mt-2 text-xl font-semibold text-slate-950">{{ $broadcast->name }}</h3>
                    <p class="mt-1 text-sm text-slate-500">
                        @if ($isDraft)
                            Not sent yet. Skip reasons are based on each person's current email and unsubscribe flags.
                        @else
                            {{ number_format($recipients->total()) }} {{ $hasFilter ? 'matching' : '' }} {{ \Illuminate\Support\Str::plural('recipient', $recipients->total()) }}.
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ $filterUrl() }}" class="{{ $chipClass(! $hasFilter) }}">All</a>
                    @if ($isDraft)
                        <a href="{{ $filterUrl(['reason' => 'eligible']) }}" class="{{ $chipClass($filters['reason'] === 'eligible') }}">Will receive</a>
                        @foreach (\App\Models\EmailBroadcastRecipient::SKIP_REASON_LABELS as $reason => $label)
                            @continue(in_array($reason, [\App\Models\EmailBroadcastRecipient::SKIP_POSTMARK_SUPPRESSED, \App\Models\EmailBroadcastRecipient::SKIP_CANCELLED], true))
                            <a href="{{ $filterUrl(['reason' => $reason]) }}" class="{{ $chipClass($filters['reason'] === $reason) }}">{{ $label }}</a>
                        @endforeach
                    @else
                        @foreach (\App\Models\EmailBroadcastRecipient::STATUS_LABELS as $status => $label)
                            <a href="{{ $filterUrl(['status' => $status]) }}" class="{{ $chipClass($filters['status'] === $status && $filters['reason'] === '' && ! $filters['unknown']) }}">{{ $label }}</a>
                        @endforeach
                        <a href="{{ $filterUrl(['unknown' => 1]) }}" class="{{ $chipClass($filters['unknown']) }}">Unknown</a>
                        @if ($filters['reason'] !== '')
                            <span class="crm-chip h-9 border-sky-200 bg-sky-50 text-sky-700">{{ $reasonLabel($filters['reason']) }}</span>
                        @endif
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Person</th>
                            <th class="px-6 py-3">Email</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3">Skip reason</th>
                            <th class="px-6 py-3">Sent</th>
                            <th class="px-6 py-3">Error</th>
                            <th class="px-6 py-3">Unsubscribed</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($recipients as $recipient)
                            @php
                                $decision = $decisions[$recipient->id] ?? null;
                                $email = $isDraft ? ($decision['email'] ?? $recipient->person?->email) : ($recipient->email ?? $recipient->person?->email);
                                $reason = $isDraft ? ($decision['skip_reason'] ?? null) : $recipient->skip_reason;
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-6 py-3">
                                    @if ($recipient->person)
                                        <a href="{{ route('people.show', $recipient->person) }}" class="font-semibold text-slate-900 hover:text-sky-700">{{ $recipient->person->full_name ?: 'Unnamed person' }}</a>
                                    @else
                                        <span class="text-slate-400">Deleted person</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-slate-600">{{ $email ?: '—' }}</td>
                                <td class="px-6 py-3 text-slate-600">
                                    @if ($isDraft)
                                        {{ $reason ? 'Will skip' : 'Will receive' }}
                                    @else
                                        {{ $recipient->statusLabel() }}
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-slate-600">{{ $reasonLabel($reason) ?? '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-3 text-slate-600">{{ $recipient->sent_at?->toDayDateTimeString() ?? '—' }}</td>
                                <td class="max-w-xs px-6 py-3 text-slate-600">
                                    @if ($recipient->error)
                                        <span class="block truncate text-rose-700" title="{{ $recipient->error }}">{{ \Illuminate\Support\Str::limit($recipient->error, 120) }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-3 text-slate-600">{{ $recipient->unsubscribed_at?->toDayDateTimeString() ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-8 text-center text-slate-500">No recipients match.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($recipients->hasPages())
                <div class="border-t border-slate-200 px-6 py-4">
                    {{ $recipients->links() }}
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
