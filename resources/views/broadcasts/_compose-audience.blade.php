{{-- Expects: $broadcast (draft), $summary (BroadcastEligibility::summarize()) --}}
@php
    $recipientsUrl = fn (array $query = []) => route('broadcasts.recipients', [$broadcast, ...$query]);
@endphp
<section class="crm-panel overflow-hidden">
    <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-5">
        <div class="min-w-0">
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Audience</p>
            <p class="mt-1 text-sm text-slate-500">
                Captured from <span class="font-semibold text-slate-700">{{ $broadcast->sourceLabel() }}</span>
                @if ($broadcast->audience_captured_at)
                    <span title="{{ $broadcast->audience_captured_at->toDayDateTimeString() }}">{{ $broadcast->audience_captured_at->diffForHumans() }}</span>
                @endif
            </p>
            @if (! empty($broadcast->audience_summary))
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ((array) $broadcast->audience_summary as $chip)
                        <span class="crm-chip">{{ $chip }}</span>
                    @endforeach
                </div>
            @endif
        </div>
        <a href="{{ $recipientsUrl() }}" class="crm-button-secondary shrink-0 gap-2">
            <x-lucide-users class="h-4 w-4" />
            Recipients
        </a>
    </div>

    <div class="px-6 py-5">
        <div class="grid gap-3 sm:grid-cols-2">
            <a href="{{ $recipientsUrl(['reason' => 'eligible']) }}" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 transition hover:border-emerald-300">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">Will receive</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-900" data-testid="audience-eligible">{{ number_format($summary['eligible']) }}</p>
            </a>
            <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Captured</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($summary['total']) }}</p>
            </div>
        </div>

        @if (! empty($summary['skipped']))
            <p class="mt-5 text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Skipped</p>
            <ul class="mt-2 divide-y divide-slate-100 rounded-2xl border border-slate-200">
                @foreach ($summary['skipped'] as $reason => $count)
                    <li>
                        <a href="{{ $recipientsUrl(['reason' => $reason]) }}" class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm transition hover:bg-slate-50">
                            <span class="text-slate-700">{{ App\Models\EmailBroadcastRecipient::SKIP_REASON_LABELS[$reason] ?? str($reason)->headline() }}</span>
                            <span class="font-semibold tabular-nums text-slate-900">{{ number_format($count) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-slate-500">Based on each person's current email and unsubscribe flags. Final when the broadcast is sent.</p>
        @else
            <p class="mt-4 text-sm text-slate-500">Nobody is skipped.</p>
        @endif
    </div>
</section>
