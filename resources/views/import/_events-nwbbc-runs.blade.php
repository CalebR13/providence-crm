@php
    $activeEventsNwbbcRun = $eventsNwbbcRuns->first(fn ($run) => in_array($run->status, ['queued', 'running'], true));
@endphp

<div
    data-events-nwbbc-runs
    @if ($activeEventsNwbbcRun)
        hx-get="{{ route('import.events-nwbbc.runs.status') }}"
        hx-trigger="every 6s"
        hx-swap="outerHTML"
    @endif
    class="space-y-6"
>
    @if ($activeEventsNwbbcRun)
        @php
            $progressPercentage = $activeEventsNwbbcRun->progressPercentage();
            $activeEventCount = count($activeEventsNwbbcRun->summary['event_ids'] ?? []);
        @endphp
        <section class="rounded-2xl border border-sky-200 bg-sky-50/80 p-5 text-sm text-sky-950 shadow-sm shadow-sky-950/5" aria-live="polite">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-700">Active Run</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">Run #{{ $activeEventsNwbbcRun->id }} is {{ str($activeEventsNwbbcRun->status)->title() }}</h3>
                    <p class="mt-1 text-sm text-sky-900">{{ $activeEventsNwbbcRun->progress_message ?: 'Waiting for the next status update.' }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('import.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $activeEventsNwbbcRun) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary bg-white">View details</a>
                    <form method="POST" action="{{ route('import.pipedrive.runs.cancel', $activeEventsNwbbcRun) }}" onsubmit="return confirm('Cancel events.nwbbc.com run #{{ $activeEventsNwbbcRun->id }}? A running import will stop at the next safe checkpoint.');">
                        @csrf
                        <button type="submit" class="crm-button-secondary border-rose-200 bg-white text-rose-700 hover:bg-rose-50">Cancel</button>
                    </form>
                </div>
            </div>
            <div class="mt-4">
                <div class="h-2 overflow-hidden rounded-full bg-white ring-1 ring-sky-100">
                    <div class="h-full rounded-full bg-sky-600 transition-all" style="width: {{ $progressPercentage ?? ($activeEventsNwbbcRun->status === 'queued' ? 8 : 18) }}%"></div>
                </div>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs font-medium text-sky-800">
                    <span>{{ number_format($activeEventCount) }} {{ str('event')->plural($activeEventCount) }} selected</span>
                    <span>
                        @if ($activeEventsNwbbcRun->progress_total)
                            {{ number_format($activeEventsNwbbcRun->progress_current) }} / {{ number_format($activeEventsNwbbcRun->progress_total) }} · {{ $progressPercentage }}%
                        @else
                            {{ str($activeEventsNwbbcRun->progress_step ?? 'working')->replace('-', ' ')->title() }}
                        @endif
                    </span>
                </div>
            </div>
        </section>
    @endif

    @if ($eventsNwbbcRuns->isNotEmpty())
        <section class="crm-panel p-6 sm:p-8">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-slate-950">Recent Runs</h3>
                    <p class="mt-1 text-sm text-slate-500">Status updates refresh here without reloading your event selection.</p>
                </div>
                <button type="button" hx-get="{{ route('import.events-nwbbc.runs.status') }}" hx-target="closest [data-events-nwbbc-runs]" hx-swap="outerHTML" class="crm-button-secondary">Refresh status</button>
            </div>
            <div class="mt-4 overflow-x-auto rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Run</th>
                            <th class="px-4 py-3 font-semibold">Mode</th>
                            <th class="px-4 py-3 font-semibold">Events</th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                            <th class="px-4 py-3 font-semibold">Progress</th>
                            <th class="px-4 py-3 font-semibold">Started</th>
                            <th class="px-4 py-3 font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @foreach ($eventsNwbbcRuns as $run)
                            @php
                                $eventCount = count($run->summary['event_ids'] ?? []);
                                $progressPercentage = $run->progressPercentage();
                                $reviewCount = (int) (($run->pending_review_items_count ?? 0) + ($run->approved_review_items_count ?? 0) + ($run->skipped_review_items_count ?? 0));
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-4 font-semibold text-slate-950">
                                    <a href="{{ route('import.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="hover:text-sky-700">#{{ $run->id }}</a>
                                </td>
                                <td class="px-4 py-4 text-slate-700">{{ str($run->mode)->replace('-', ' ')->title() }}</td>
                                <td class="px-4 py-4 text-slate-700">
                                    {{ number_format($eventCount) }}
                                    @if ($reviewCount > 0)
                                        <p class="mt-1 text-xs text-amber-700">{{ number_format($reviewCount) }} review {{ str('item')->plural($reviewCount) }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-4">
                                    <span @class([
                                        'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold uppercase tracking-[0.14em]',
                                        'bg-amber-100 text-amber-700' => $run->status === 'queued',
                                        'bg-sky-100 text-sky-700' => $run->status === 'running',
                                        'bg-emerald-100 text-emerald-700' => $run->status === 'completed',
                                        'bg-rose-100 text-rose-700' => $run->status === 'failed',
                                        'bg-slate-100 text-slate-700' => $run->status === 'canceled' || ! in_array($run->status, ['queued', 'running', 'completed', 'failed', 'canceled'], true),
                                    ])>{{ str($run->status)->title() }}</span>
                                </td>
                                <td class="min-w-56 px-4 py-4 text-slate-700">
                                    <p class="truncate text-xs text-slate-500" title="{{ $run->progress_message }}">{{ $run->progress_message ?: str($run->progress_step ?? 'progress')->replace('-', ' ')->title() }}</p>
                                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-sky-500" style="width: {{ $progressPercentage ?? ($run->status === 'completed' ? 100 : 10) }}%"></div>
                                    </div>
                                </td>
                                <td class="px-4 py-4 text-slate-700">{{ \App\Support\LocalDateTime::format($run->started_at, 'M j, g:i A') ?? 'Queued' }}</td>
                                <td class="px-4 py-4 text-slate-700">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('import.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary">View details</a>
                                        @if ($run->mode === 'dry-run' && $run->status === 'completed')
                                            <form method="POST" action="{{ route('import.events-nwbbc.runs.sync-approved', $run) }}" onsubmit="return confirm('Sync these events using approved review decisions from run #{{ $run->id }}? Unapproved attendees will be skipped.');">
                                                @csrf
                                                <button type="submit" class="crm-button-primary">Sync approved</button>
                                            </form>
                                        @endif
                                        @if (in_array($run->status, ['queued', 'running'], true))
                                            <form method="POST" action="{{ route('import.pipedrive.runs.cancel', $run) }}" onsubmit="return confirm('Cancel events.nwbbc.com run #{{ $run->id }}? A running import will stop at the next safe checkpoint.');">
                                                @csrf
                                                <button type="submit" class="crm-button-secondary border-rose-200 text-rose-700 hover:bg-rose-50">Cancel</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
