<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Data Import</h2>
            <p class="mt-2 text-sm text-slate-300">Import historical event attendance from Pipedrive deals and activities.</p>
        </div>
    </x-slot>

    @php
        $hasActiveImportRun = $pipedriveEventAttendanceRuns->contains(fn ($run) => in_array($run->status, ['queued', 'running'], true));
    @endphp

    <x-import.layout active="pipedrive-event-attendance">
        <section class="crm-panel p-6 sm:p-8">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h3 class="text-xl font-semibold text-slate-950">Pipedrive Event Attendance</h3>
                    <p class="mt-2 max-w-3xl text-sm text-slate-500">Match Pipedrive deal and activity titles to NW Bridge events, then create historical church and person attendance.</p>
                </div>
                <div @class([
                    'rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em]',
                    'bg-emerald-100 text-emerald-700' => $pipedriveConfigured,
                    'bg-rose-100 text-rose-700' => ! $pipedriveConfigured,
                ])>
                    {{ $pipedriveConfigured ? 'Configured' : 'Missing API Key' }}
                </div>
            </div>

            <form method="POST" action="{{ route('import.pipedrive.event-attendance.process') }}" enctype="multipart/form-data" class="mt-6 rounded-2xl border border-slate-200 bg-slate-50 p-5" onsubmit="return event.submitter?.formAction.includes('/dry-run') || confirm('Import Pipedrive event attendance now? Run a dry run first to review matches.');">
                @csrf
                <label for="pipedrive_event_attendance_archive_path" class="text-sm font-semibold text-slate-950">Source</label>
                <p class="mt-1 text-sm text-slate-500">Leave blank to use the Pipedrive API, or upload a ZIP from the Pipedrive archive process.</p>
                <input id="pipedrive_event_attendance_archive_path" type="file" name="archive_zip" accept=".zip,application/zip" class="crm-input mt-3 w-full max-w-xl">
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <button type="submit" formaction="{{ route('import.pipedrive.event-attendance.dry-run') }}" class="crm-button-secondary">Dry run</button>
                    <button type="submit" formaction="{{ route('import.pipedrive.event-attendance.process') }}" class="crm-button-primary">Import attendance</button>
                </div>
            </form>

            @if (($result['tab'] ?? null) === 'pipedrive-event-attendance')
                <div @class([
                    'mt-8 rounded-2xl border p-6 text-sm',
                    'border-amber-200 bg-amber-50 text-amber-900' => ($result['status'] ?? null) === 'queued',
                    'border-rose-200 bg-rose-50 text-rose-900' => in_array(($result['status'] ?? null), ['error', 'canceled'], true),
                    'border-sky-200 bg-sky-50 text-sky-900' => ! in_array(($result['status'] ?? null), ['queued', 'error', 'canceled'], true),
                ])>
                    <p class="font-semibold">
                        @if (($result['status'] ?? null) === 'queued')
                            {{ ($result['mode'] ?? null) === 'dry-run' ? 'Pipedrive event attendance dry run queued' : 'Pipedrive event attendance import queued' }}
                        @elseif (($result['status'] ?? null) === 'canceled')
                            Pipedrive event attendance run canceled
                        @else
                            Pipedrive event attendance result
                        @endif
                    </p>
                    <p class="mt-1">Status: {{ str($result['status'] ?? 'unknown')->title() }}</p>
                    <pre class="mt-4 max-h-96 overflow-auto rounded-2xl bg-slate-950 p-4 text-xs leading-5 text-slate-100">{{ $result['output'] ?? 'No output captured.' }}</pre>
                </div>
            @endif
        </section>

        @if ($pipedriveEventAttendanceRuns->isNotEmpty())
            <section class="crm-panel p-6 sm:p-8">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="text-lg font-semibold text-slate-950">Recent Runs</h3>
                    <a href="{{ route('import.pipedrive.event-attendance.index') }}" class="crm-button-secondary">Refresh status</a>
                </div>
                <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500">
                            <tr>
                                <th class="px-4 py-3 font-semibold">Run</th>
                                <th class="px-4 py-3 font-semibold">Mode</th>
                                <th class="px-4 py-3 font-semibold">Source</th>
                                <th class="px-4 py-3 font-semibold">Status</th>
                                <th class="px-4 py-3 font-semibold">Started</th>
                                <th class="px-4 py-3 font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($pipedriveEventAttendanceRuns as $run)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-4 font-semibold text-slate-950">
                                        <a href="{{ route('import.pipedrive.event-attendance.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="hover:text-sky-700">#{{ $run->id }}</a>
                                    </td>
                                    <td class="px-4 py-4 text-slate-700">{{ str($run->mode)->replace('-', ' ')->title() }}</td>
                                    <td class="px-4 py-4 text-slate-700">{{ str($run->source)->title() }}</td>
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
                                    <td class="px-4 py-4 text-slate-700">{{ \App\Support\LocalDateTime::format($run->started_at, 'M j, g:i A') ?? 'Queued' }}</td>
                                    <td class="px-4 py-4 text-slate-700">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <a href="{{ route('import.pipedrive.event-attendance.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary">View details</a>
                                            @if (in_array($run->status, ['queued', 'running'], true))
                                                <form method="POST" action="{{ route('import.pipedrive.runs.cancel', $run) }}" onsubmit="return confirm('Cancel Pipedrive event attendance run #{{ $run->id }}?');">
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
    </x-import.layout>

    @if ($hasActiveImportRun)
        <script>
            window.setTimeout(() => window.location.reload(), 8000);
        </script>
    @endif
</x-app-layout>
