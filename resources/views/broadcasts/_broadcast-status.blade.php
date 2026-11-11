{{-- Usage: @include('broadcasts._broadcast-status', ['broadcast' => $broadcast]) --}}
@php
    $statusClass = match ($broadcast->status) {
        App\Models\EmailBroadcast::STATUS_SENDING => 'bg-sky-50 text-sky-700 ring-sky-200',
        App\Models\EmailBroadcast::STATUS_SENT => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        App\Models\EmailBroadcast::STATUS_CANCELLED => 'bg-amber-50 text-amber-800 ring-amber-200',
        default => 'bg-slate-100 text-slate-700 ring-slate-200',
    };
@endphp
<span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $statusClass }}">
    @if ($broadcast->isSending())
        <x-lucide-loader-circle class="h-3.5 w-3.5 animate-spin" />
    @endif
    {{ $broadcast->statusLabel() }}
</span>
