{{-- Live counters, status and actions for a queued broadcast. Polls itself while sending.
     Expects: $broadcast, $skippedByReason (reason => count), $unknownCount --}}
@php
    $recipientsUrl = fn (array $query = []) => route('broadcasts.recipients', [$broadcast, ...$query]);
    $tiles = [
        ['label' => 'Recipients', 'value' => $broadcast->recipient_count, 'query' => [], 'class' => 'border-slate-200 bg-white text-slate-900'],
        ['label' => 'Eligible', 'value' => $broadcast->eligible_count, 'query' => [], 'class' => 'border-slate-200 bg-white text-slate-900'],
        ['label' => 'Sent', 'value' => $broadcast->sent_count, 'query' => ['status' => 'sent'], 'class' => 'border-emerald-200 bg-emerald-50 text-emerald-900'],
        ['label' => 'Failed', 'value' => $broadcast->failed_count, 'query' => ['status' => 'failed'], 'class' => $broadcast->failed_count > 0 ? 'border-rose-200 bg-rose-50 text-rose-900' : 'border-slate-200 bg-white text-slate-900'],
        ['label' => 'Skipped', 'value' => $broadcast->skipped_count, 'query' => ['status' => 'skipped'], 'class' => 'border-slate-200 bg-white text-slate-900'],
        ['label' => 'Unsubscribed', 'value' => $broadcast->unsubscribed_count, 'query' => [], 'class' => 'border-slate-200 bg-white text-slate-900'],
        ['label' => 'Unknown', 'value' => $unknownCount, 'query' => ['unknown' => 1], 'class' => $unknownCount > 0 ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-slate-200 bg-white text-slate-900'],
    ];
@endphp
<div
    id="broadcast-progress"
    class="space-y-6"
    @if ($broadcast->isSending())
        hx-get="{{ route('broadcasts.progress', $broadcast) }}"
        hx-trigger="every 5s"
        hx-swap="outerHTML"
    @endif
>
    <section class="crm-panel overflow-hidden">
        <div class="flex flex-col gap-3 border-b border-slate-200 px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Progress</p>
                @include('broadcasts._broadcast-status', ['broadcast' => $broadcast])
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($broadcast->failed_count > 0 && in_array($broadcast->status, [App\Models\EmailBroadcast::STATUS_SENDING, App\Models\EmailBroadcast::STATUS_SENT], true))
                    <form method="POST" action="{{ route('broadcasts.retry-failed', $broadcast) }}" onsubmit="return confirm('Send again to the recipients that failed?')">
                        @csrf
                        <button type="submit" class="crm-button-secondary gap-2">
                            <x-lucide-rotate-ccw class="h-4 w-4" />
                            Retry failed ({{ number_format($broadcast->failed_count) }})
                        </button>
                    </form>
                @endif
                @if ($broadcast->isSending())
                    <form method="POST" action="{{ route('broadcasts.cancel', $broadcast) }}" onsubmit="return confirm('Cancel this broadcast? Recipients not yet sent to will be skipped.')">
                        @csrf
                        <button type="submit" class="crm-button-secondary gap-2 text-rose-700 hover:border-rose-300 hover:text-rose-800">
                            <x-lucide-ban class="h-4 w-4" />
                            Cancel sending
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <div class="grid gap-3 px-6 py-5 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-7">
            @foreach ($tiles as $tile)
                <a href="{{ $recipientsUrl($tile['query']) }}" class="rounded-2xl border px-4 py-3 transition hover:shadow-sm {{ $tile['class'] }}">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] opacity-70">{{ $tile['label'] }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">{{ number_format($tile['value']) }}</p>
                </a>
            @endforeach
        </div>

        @if ($skippedByReason !== [])
            <div class="border-t border-slate-200 px-6 py-5">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Skipped by reason</p>
                <ul class="mt-2 divide-y divide-slate-100 rounded-2xl border border-slate-200">
                    @foreach ($skippedByReason as $reason => $count)
                        <li>
                            <a href="{{ $recipientsUrl(['status' => 'skipped', 'reason' => $reason]) }}" class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm transition hover:bg-slate-50">
                                <span class="text-slate-700">{{ App\Models\EmailBroadcastRecipient::SKIP_REASON_LABELS[$reason] ?? str($reason)->headline() }}</span>
                                <span class="font-semibold tabular-nums text-slate-900">{{ number_format($count) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($unknownCount > 0)
            <div class="border-t border-amber-200 bg-amber-50 px-6 py-4 text-sm text-amber-900">
                <p class="flex items-start gap-2">
                    <x-lucide-triangle-alert class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{{ trans_choice(':count recipient has|:count recipients have', $unknownCount) }} been "sending" for too long. They may or may not have received the email, so they are not retried automatically.</span>
                </p>
            </div>
        @endif

        <dl class="grid gap-4 border-t border-slate-200 px-6 py-5 text-sm sm:grid-cols-3">
            <div>
                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Queued</dt>
                <dd class="mt-1 text-slate-800">{{ $broadcast->queued_at?->toDayDateTimeString() ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Completed</dt>
                <dd class="mt-1 text-slate-800">{{ $broadcast->completed_at?->toDayDateTimeString() ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Cancelled</dt>
                <dd class="mt-1 text-slate-800">{{ $broadcast->cancelled_at?->toDayDateTimeString() ?? '—' }}</dd>
            </div>
        </dl>
    </section>
</div>
