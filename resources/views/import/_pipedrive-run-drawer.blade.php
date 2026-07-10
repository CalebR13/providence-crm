@php
    $progressPercentage = $run->progressPercentage();
    $runLabel = match ($run->type) {
        'pipedrive_event_attendance' => 'Pipedrive Event Attendance Run',
        'events_nwbbc' => 'events.nwbbc.com Run',
        default => 'Pipedrive Run',
    };
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-3xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">{{ $runLabel }}</p>
                <h3 class="truncate text-xl font-semibold text-slate-950">Run #{{ $run->id }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ str($run->mode)->replace('-', ' ')->title() }} from {{ str($run->source)->title() }}</p>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <span @class([
                'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold uppercase tracking-[0.14em]',
                'bg-amber-100 text-amber-700' => $run->status === 'queued',
                'bg-sky-100 text-sky-700' => $run->status === 'running',
                'bg-emerald-100 text-emerald-700' => $run->status === 'completed',
                'bg-rose-100 text-rose-700' => $run->status === 'failed',
                'bg-slate-100 text-slate-700' => $run->status === 'canceled' || ! in_array($run->status, ['queued', 'running', 'completed', 'failed', 'canceled'], true),
            ])>{{ str($run->status)->title() }}</span>

            @if (in_array($run->status, ['queued', 'running'], true))
                <form method="POST" action="{{ route('import.pipedrive.runs.cancel', $run) }}" onsubmit="return confirm('Cancel {{ strtolower($runLabel) }} #{{ $run->id }}? A running import will stop at the next safe checkpoint.');">
                    @csrf
                    <button type="submit" class="crm-button-secondary border-rose-200 text-rose-700 hover:bg-rose-50">Cancel run</button>
                </form>
            @endif
        </div>
    </div>

    <div class="space-y-5 p-5 text-sm text-slate-700">
        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="crm-muted">Started</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ \App\Support\LocalDateTime::format($run->started_at, 'M j, g:i A') ?? 'Queued' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Finished</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ \App\Support\LocalDateTime::format($run->finished_at, 'M j, g:i A') ?? 'Not finished' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Exit code</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ $run->exit_code ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Progress step</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ str($run->progress_step ?? 'progress')->replace('-', ' ')->title() }}</p>
                </div>
            </div>
            @if ($run->archive_path)
                <p class="mt-4 text-xs text-slate-500">Archive: <span class="font-mono">{{ $run->archive_path }}</span></p>
            @endif
        </section>

        @if ($run->progress_message)
            <section class="rounded-2xl border border-slate-200 p-4">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <p class="font-semibold text-slate-900">{{ $run->progress_message }}</p>
                    <p class="text-xs font-medium uppercase tracking-[0.14em] text-slate-500">{{ str($run->progress_step ?? 'progress')->replace('-', ' ')->title() }}</p>
                </div>
                <div class="mt-3">
                    <div class="h-2 overflow-hidden rounded-full bg-slate-200">
                        <div class="h-full rounded-full bg-sky-500 transition-all" style="width: {{ $progressPercentage ?? ($run->status === 'completed' ? 100 : 12) }}%"></div>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-xs text-slate-500">
                        <span>
                            @if ($run->progress_total)
                                {{ number_format($run->progress_current) }} / {{ number_format($run->progress_total) }}
                            @else
                                {{ number_format($run->progress_current) }} processed
                            @endif
                        </span>
                        <span>{{ $progressPercentage !== null ? $progressPercentage.'%' : 'Working' }}</span>
                    </div>
                </div>
            </section>
        @endif

        @if ($run->error)
            <p class="rounded-xl bg-rose-50 p-3 text-sm text-rose-800">{{ $run->error }}</p>
        @endif

        <section>
            <div class="mb-2 flex items-center justify-between">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Log Output</p>
            </div>
            <pre class="max-h-[32rem] overflow-auto rounded-2xl bg-slate-950 p-4 text-xs leading-5 text-slate-100">{{ $run->output ?: 'No output yet.' }}</pre>
        </section>
    </div>
</aside>
