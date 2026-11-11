{{-- Review & send modal. Expects: $broadcast, $sender, $summary, $requirementErrors; parent x-data has reviewOpen and confirmed. --}}
@php
    $eligibleCount = (int) $summary['eligible'];
    $skippedCount = array_sum($summary['skipped']);
    $canSend = $requirementErrors === [];
@endphp
<div
    x-show="reviewOpen"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-950/50 px-4 py-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="review-send-title"
    {{-- Backdrop click closes. Not @click.outside on the panel: for a real click, Alpine shows
         the modal before the outside listener runs, so the opening click would close it again. --}}
    @click.self="reviewOpen = false"
>
    <div class="w-full max-w-lg rounded-2xl bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-5">
            <div>
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Review &amp; send</p>
                <h3 id="review-send-title" class="mt-2 text-xl font-semibold text-slate-950">{{ $broadcast->name }}</h3>
            </div>
            <button type="button" class="crm-drawer-icon-button" @click="reviewOpen = false" aria-label="Close">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <div class="space-y-5 px-6 py-5 text-sm">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">Will receive</dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums text-emerald-900">{{ number_format($eligibleCount) }}</dd>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Skipped</dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($skippedCount) }}</dd>
                </div>
            </dl>

            <dl class="space-y-2">
                <div class="flex gap-3">
                    <dt class="w-20 shrink-0 text-slate-500">Subject</dt>
                    <dd class="min-w-0 break-words font-semibold text-slate-900">{{ $broadcast->subject ?: '(none)' }}</dd>
                </div>
                <div class="flex gap-3">
                    <dt class="w-20 shrink-0 text-slate-500">From</dt>
                    <dd class="min-w-0 break-words text-slate-900">{{ $sender->fromName }} &lt;{{ $sender->fromAddress }}&gt;</dd>
                </div>
                @if ($sender->replyTo)
                    <div class="flex gap-3">
                        <dt class="w-20 shrink-0 text-slate-500">Reply-To</dt>
                        <dd class="min-w-0 break-words text-slate-900">{{ $sender->replyTo }}</dd>
                    </div>
                @endif
            </dl>

            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Before sending</p>
                @if ($canSend)
                    <p class="mt-2 flex items-center gap-2 text-emerald-700">
                        <x-lucide-circle-check class="h-4 w-4 shrink-0" />
                        Everything is ready.
                    </p>
                @else
                    <ul class="mt-2 space-y-1.5">
                        @foreach ($requirementErrors as $requirement)
                            <li class="flex items-start gap-2 text-rose-700">
                                <x-lucide-circle-x class="mt-0.5 h-4 w-4 shrink-0" />
                                <span>{{ $requirement }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <form method="POST" action="{{ route('broadcasts.send', $broadcast) }}" class="space-y-4 border-t border-slate-200 px-6 py-5">
            @csrf
            @if ($canSend)
                <label class="flex items-start gap-3 text-sm text-slate-700">
                    <input type="checkbox" x-model="confirmed" class="mt-0.5 rounded border-slate-300 text-cyan-700 focus:ring-cyan-600">
                    <span>I've checked the test email and want to send this to {{ trans_choice(':count person|:count people', $eligibleCount, ['count' => number_format($eligibleCount)]) }} now.</span>
                </label>
            @endif
            <div class="flex items-center justify-end gap-2">
                <button type="button" class="crm-button-secondary" @click="reviewOpen = false">Cancel</button>
                <button
                    type="submit"
                    class="crm-button-primary gap-2 disabled:cursor-not-allowed disabled:opacity-50"
                    @if ($canSend) :disabled="! confirmed" @else disabled @endif
                >
                    <x-lucide-send class="h-4 w-4" />
                    Send to {{ trans_choice(':count person|:count people', $eligibleCount, ['count' => number_format($eligibleCount)]) }}
                </button>
            </div>
        </form>
    </div>
</div>
