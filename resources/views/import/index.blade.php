<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Data Import</h2>
            <p class="mt-2 text-sm text-slate-300">Import interest cards from CSV files or synchronize people and churches from Pipedrive.</p>
        </div>
    </x-slot>

    @php
        $hasActiveImportRun = $pipedriveRuns->contains(fn ($run) => in_array($run->status, ['queued', 'running'], true))
            || $pipedriveEventAttendanceRuns->contains(fn ($run) => in_array($run->status, ['queued', 'running'], true))
            || $eventsNwbbcRuns->contains(fn ($run) => in_array($run->status, ['queued', 'running'], true));
    @endphp

    <div class="crm-shell space-y-8">
        <div class="crm-panel p-6 sm:p-8">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h3 class="text-xl font-semibold text-slate-950">Pipedrive Import</h3>
                    <p class="mt-2 max-w-3xl text-sm text-slate-500">Synchronize Pipedrive organizations and people into NW Bridge. This imports churches, people, roles, spouse links, and maps Pipedrive lead types into recruiting interest levels.</p>
                </div>
                <div @class([
                    'rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em]',
                    'bg-emerald-100 text-emerald-700' => $pipedriveConfigured,
                    'bg-rose-100 text-rose-700' => ! $pipedriveConfigured,
                ])>
                    {{ $pipedriveConfigured ? 'Configured' : 'Missing API Key' }}
                </div>
            </div>

            <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-sm font-semibold text-slate-950">Churches</p>
                    <p class="mt-2 text-sm text-slate-500">Organizations become churches with persistent Pipedrive IDs and parsed names like Church Name (City, State).</p>
                </div>
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-sm font-semibold text-slate-950">People</p>
                    <p class="mt-2 text-sm text-slate-500">Persons become people with persistent Pipedrive IDs, contact details, status, churches, and notes.</p>
                </div>
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-sm font-semibold text-slate-950">Roles and Spouses</p>
                    <p class="mt-2 text-sm text-slate-500">Titles and student status become app roles. Spouse links are resolved after people import.</p>
                </div>
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-sm font-semibold text-slate-950">Lead Pipeline</p>
                    <p class="mt-2 text-sm text-slate-500">Pipedrive lead types map into Aware, Engaged, Applied, Committed, and Not Interested.</p>
                </div>
            </div>

            @if (! $pipedriveConfigured)
                <div class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                    <p class="font-semibold">PIPEDRIVE_API_KEY is not configured.</p>
                    <p class="mt-1">Direct API imports need the key. Archive ZIP uploads can still run without it.</p>
                </div>
            @endif

            <div class="mt-6 grid gap-4 lg:grid-cols-2">
                <form method="POST" action="{{ route('import.pipedrive.dry-run') }}" enctype="multipart/form-data" class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                    @csrf
                    <label for="pipedrive_dry_run_archive_path" class="text-sm font-semibold text-slate-950">Dry run source</label>
                    <p class="mt-1 text-sm text-slate-500">Leave blank for Pipedrive API, or upload a ZIP from the Pipedrive archive process.</p>
                    <input id="pipedrive_dry_run_archive_path" type="file" name="archive_zip" accept=".zip,application/zip" class="crm-input mt-3 w-full">
                    <button type="submit" class="crm-button-secondary mt-4">Run dry run</button>
                </form>
                <form method="POST" action="{{ route('import.pipedrive.process') }}" enctype="multipart/form-data" class="rounded-2xl border border-slate-200 bg-slate-50 p-4" onsubmit="return confirm('Import from Pipedrive/archive now? This will create and update CRM records.');">
                    @csrf
                    <label for="pipedrive_import_archive_path" class="text-sm font-semibold text-slate-950">Import source</label>
                    <p class="mt-1 text-sm text-slate-500">Leave blank for Pipedrive API, or upload a ZIP from the Pipedrive archive process.</p>
                    <input id="pipedrive_import_archive_path" type="file" name="archive_zip" accept=".zip,application/zip" class="crm-input mt-3 w-full">
                    <button type="submit" class="crm-button-primary mt-4">Import from Pipedrive</button>
                </form>
            </div>

            @if (($result['tab'] ?? null) === 'pipedrive')
                <div @class([
                    'mt-8 rounded-2xl border p-6 text-sm',
                    'border-emerald-200 bg-emerald-50 text-emerald-900' => ($result['status'] ?? null) === 'success' && ($result['mode'] ?? null) === 'import',
                    'border-sky-200 bg-sky-50 text-sky-900' => ($result['status'] ?? null) === 'success' && ($result['mode'] ?? null) === 'dry-run',
                    'border-amber-200 bg-amber-50 text-amber-900' => ($result['status'] ?? null) === 'queued',
                    'border-rose-200 bg-rose-50 text-rose-900' => in_array(($result['status'] ?? null), ['error', 'canceled'], true),
                ])>
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="font-semibold">
                                @if (($result['status'] ?? null) === 'queued')
                                    {{ ($result['mode'] ?? null) === 'dry-run' ? 'Pipedrive dry run queued' : 'Pipedrive import queued' }}
                                @elseif (($result['status'] ?? null) === 'canceled')
                                    {{ ($result['mode'] ?? null) === 'dry-run' ? 'Pipedrive dry run canceled' : 'Pipedrive import canceled' }}
                                @else
                                    {{ ($result['mode'] ?? null) === 'dry-run' ? 'Pipedrive dry run complete' : 'Pipedrive import complete' }}
                                @endif
                            </p>
                            <p class="mt-1">Status: {{ str($result['status'] ?? 'unknown')->title() }}{{ isset($result['exit_code']) ? ' · Exit code: '.$result['exit_code'] : '' }}</p>
                        </div>
                    </div>
                    <pre class="mt-4 max-h-96 overflow-auto rounded-2xl bg-slate-950 p-4 text-xs leading-5 text-slate-100">{{ $result['output'] ?? 'No output captured.' }}</pre>
                </div>
            @endif

            @if ($pipedriveRuns->isNotEmpty())
                <div class="mt-8">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <h4 class="text-lg font-semibold text-slate-950">Recent Pipedrive Runs</h4>
                        <a href="{{ route('import.index') }}" class="crm-button-secondary">Refresh status</a>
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
                                    <th class="px-4 py-3 font-semibold">Finished</th>
                                    <th class="px-4 py-3 font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @foreach ($pipedriveRuns as $run)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-4 font-semibold text-slate-950">
                                            <a href="{{ route('import.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="hover:text-sky-700">#{{ $run->id }}</a>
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
                                        <td class="px-4 py-4 text-slate-700">{{ \App\Support\LocalDateTime::format($run->finished_at, 'M j, g:i A') ?? 'Not finished' }}</td>
                                        <td class="px-4 py-4 text-slate-700">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <a href="{{ route('import.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary">View details</a>
                                            @if (in_array($run->status, ['queued', 'running'], true))
                                                <form method="POST" action="{{ route('import.pipedrive.runs.cancel', $run) }}" onsubmit="return confirm('Cancel Pipedrive run #{{ $run->id }}? A running import will stop at the next safe checkpoint.');">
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
                </div>
            @endif
        </div>

        <div class="crm-panel p-6 sm:p-8">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h3 class="text-xl font-semibold text-slate-950">Pipedrive Event Attendance</h3>
                    <p class="mt-2 max-w-3xl text-sm text-slate-500">Map Pipedrive deal and activity titles to event occurrences, then create historical church/person attendance using existing Pipedrive person and church references.</p>
                </div>
                <div @class([
                    'rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em]',
                    'bg-emerald-100 text-emerald-700' => $pipedriveConfigured,
                    'bg-rose-100 text-rose-700' => ! $pipedriveConfigured,
                ])>
                    {{ $pipedriveConfigured ? 'Configured' : 'Missing API Key' }}
                </div>
            </div>

            <div class="mt-6 grid gap-4 md:grid-cols-3">
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-sm font-semibold text-slate-950">Match Rules</p>
                    <p class="mt-2 text-sm text-slate-500">Titles containing an event name, or YC for Youth Conference, map to an active base event.</p>
                </div>
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-sm font-semibold text-slate-950">Year Inference</p>
                    <p class="mt-2 text-sm text-slate-500">The occurrence year comes from the activity/deal date, with a title year fallback.</p>
                </div>
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-sm font-semibold text-slate-950">Duplicate Safety</p>
                    <p class="mt-2 text-sm text-slate-500">Imported rows use external references and existing attendance checks to avoid duplicates.</p>
                </div>
            </div>

            <div class="mt-6 grid gap-4 lg:grid-cols-2">
                <form method="POST" action="{{ route('import.pipedrive.event-attendance.dry-run') }}" enctype="multipart/form-data" class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                    @csrf
                    <label for="pipedrive_event_attendance_dry_run_archive_path" class="text-sm font-semibold text-slate-950">Dry run source</label>
                    <p class="mt-1 text-sm text-slate-500">Run this first. Leave blank for Pipedrive API, or upload a ZIP from the Pipedrive archive process.</p>
                    <input id="pipedrive_event_attendance_dry_run_archive_path" type="file" name="archive_zip" accept=".zip,application/zip" class="crm-input mt-3 w-full">
                    <button type="submit" class="crm-button-secondary mt-4">Run attendance dry run</button>
                </form>
                <form method="POST" action="{{ route('import.pipedrive.event-attendance.process') }}" enctype="multipart/form-data" class="rounded-2xl border border-slate-200 bg-slate-50 p-4" onsubmit="return confirm('Import Pipedrive event attendance now? Run a dry run first to review matches.');">
                    @csrf
                    <label for="pipedrive_event_attendance_import_archive_path" class="text-sm font-semibold text-slate-950">Import source</label>
                    <p class="mt-1 text-sm text-slate-500">Creates event years and attendance rows from matched Pipedrive records.</p>
                    <input id="pipedrive_event_attendance_import_archive_path" type="file" name="archive_zip" accept=".zip,application/zip" class="crm-input mt-3 w-full">
                    <button type="submit" class="crm-button-primary mt-4">Import event attendance</button>
                </form>
            </div>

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

            @if ($pipedriveEventAttendanceRuns->isNotEmpty())
                <div class="mt-8">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <h4 class="text-lg font-semibold text-slate-950">Recent Event Attendance Runs</h4>
                        <a href="{{ route('import.index') }}" class="crm-button-secondary">Refresh status</a>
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
                                            <a href="{{ route('import.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="hover:text-sky-700">#{{ $run->id }}</a>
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
                                                <a href="{{ route('import.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary">View details</a>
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
                </div>
            @endif
        </div>

        <div class="crm-panel p-6 sm:p-8">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h3 class="text-xl font-semibold text-slate-950">Events Site Sync</h3>
                    <p class="mt-2 max-w-3xl text-sm text-slate-500">Load finalized events from production events.nwbbc.com, then choose which events to import or sync into NW Bridge attendance history.</p>
                </div>
                <div @class([
                    'rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em]',
                    'bg-emerald-100 text-emerald-700' => $eventsNwbbcConfigured,
                    'bg-rose-100 text-rose-700' => ! $eventsNwbbcConfigured,
                ])>
                    {{ $eventsNwbbcConfigured ? 'Configured' : 'Missing API Key' }}
                </div>
            </div>

            @if (! $eventsNwbbcConfigured)
                <div class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                    <p class="font-semibold">EVENTS_NWBBC_API_KEY is not configured.</p>
                    <p class="mt-1">Set EVENTS_NWBBC_URL and EVENTS_NWBBC_API_KEY before loading events from production.</p>
                </div>
            @endif

            <div class="mt-6 flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('import.events-nwbbc.load') }}">
                    @csrf
                    <button type="submit" class="crm-button-secondary">Load production events</button>
                </form>
                <p class="text-sm text-slate-500">Loaded events stay on this page session until you load again.</p>
            </div>

            @if (($result['tab'] ?? null) === 'events-nwbbc')
                <div @class([
                    'mt-6 rounded-2xl border p-4 text-sm',
                    'border-emerald-200 bg-emerald-50 text-emerald-900' => ($result['status'] ?? null) === 'success',
                    'border-amber-200 bg-amber-50 text-amber-900' => ($result['status'] ?? null) === 'queued',
                    'border-rose-200 bg-rose-50 text-rose-900' => in_array(($result['status'] ?? null), ['error', 'canceled'], true),
                ])>
                    <p class="font-semibold">
                        @if (($result['status'] ?? null) === 'queued')
                            {{ ($result['mode'] ?? null) === 'dry-run' ? 'events.nwbbc.com dry run queued' : 'events.nwbbc.com sync queued' }}
                        @else
                            events.nwbbc.com result
                        @endif
                    </p>
                    <p class="mt-1">Status: {{ str($result['status'] ?? 'unknown')->title() }}</p>
                    <pre class="mt-4 max-h-72 overflow-auto rounded-2xl bg-slate-950 p-4 text-xs leading-5 text-slate-100">{{ $result['output'] ?? 'No output captured.' }}</pre>
                </div>
            @endif

            @if (count($eventsNwbbcEvents))
                <form method="POST" class="mt-8">
                    @csrf
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <h4 class="text-lg font-semibold text-slate-950">Production Events</h4>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="submit" formaction="{{ route('import.events-nwbbc.dry-run') }}" class="crm-button-secondary">Dry run selected</button>
                            <button type="submit" formaction="{{ route('import.events-nwbbc.process') }}" class="crm-button-primary" onclick="return confirm('Sync selected events from events.nwbbc.com now? Run a dry run first if you need to review changes.');">Sync selected</button>
                        </div>
                    </div>
                    <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 font-semibold">Select</th>
                                    <th class="px-4 py-3 font-semibold">Event</th>
                                    <th class="px-4 py-3 font-semibold">Dates</th>
                                    <th class="px-4 py-3 font-semibold">People</th>
                                    <th class="px-4 py-3 font-semibold">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @foreach ($eventsNwbbcEvents as $event)
                                    @php
                                        $eventfulId = (int) data_get($event, 'id');
                                        $isLinked = in_array($eventfulId, $eventsNwbbcLinkedEventIds, true);
                                    @endphp
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-4">
                                            <input type="checkbox" name="event_ids[]" value="{{ $eventfulId }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        </td>
                                        <td class="px-4 py-4">
                                            <p class="font-semibold text-slate-950">{{ data_get($event, 'title') }}</p>
                                            <p class="mt-1 text-xs text-slate-500">Eventful #{{ $eventfulId }}</p>
                                        </td>
                                        <td class="px-4 py-4 text-slate-700">
                                            {{ data_get($event, 'starts_at') ? \App\Support\LocalDateTime::format(data_get($event, 'starts_at'), 'M j, Y') : 'Unscheduled' }}
                                        </td>
                                        <td class="px-4 py-4 text-slate-700">
                                            {{ number_format((int) data_get($event, 'registree_count', 0)) }} registered · {{ number_format((int) data_get($event, 'checkin_count', 0)) }} checked in
                                        </td>
                                        <td class="px-4 py-4">
                                            <span @class([
                                                'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold uppercase tracking-[0.14em]',
                                                'bg-emerald-100 text-emerald-700' => $isLinked,
                                                'bg-slate-100 text-slate-700' => ! $isLinked,
                                            ])>{{ $isLinked ? 'Linked' : 'New' }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </form>
            @endif

            @if ($eventsNwbbcLinkedEventYears->isNotEmpty())
                <div class="mt-8">
                    <h4 class="text-lg font-semibold text-slate-950">Linked Eventful Events</h4>
                    <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 font-semibold">NW Bridge Event</th>
                                    <th class="px-4 py-3 font-semibold">Eventful ID</th>
                                    <th class="px-4 py-3 font-semibold">Last Synced</th>
                                    <th class="px-4 py-3 font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @foreach ($eventsNwbbcLinkedEventYears as $row)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-4 font-semibold text-slate-950">{{ $row['event_year']->display_name }}</td>
                                        <td class="px-4 py-4 text-slate-700">#{{ $row['eventful_id'] }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ \App\Support\LocalDateTime::format($row['reference']->last_synced_at, 'M j, g:i A') ?? 'Not recorded' }}</td>
                                        <td class="px-4 py-4">
                                            <form method="POST" action="{{ route('import.events-nwbbc.process') }}" onsubmit="return confirm('Sync {{ $row['event_year']->display_name }} from events.nwbbc.com now?');">
                                                @csrf
                                                <input type="hidden" name="event_ids[]" value="{{ $row['eventful_id'] }}">
                                                <button type="submit" class="crm-button-secondary">Sync now</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($eventsNwbbcRuns->isNotEmpty())
                <div class="mt-8">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <h4 class="text-lg font-semibold text-slate-950">Recent Events Site Runs</h4>
                        <a href="{{ route('import.index') }}" class="crm-button-secondary">Refresh status</a>
                    </div>
                    <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 font-semibold">Run</th>
                                    <th class="px-4 py-3 font-semibold">Mode</th>
                                    <th class="px-4 py-3 font-semibold">Events</th>
                                    <th class="px-4 py-3 font-semibold">Status</th>
                                    <th class="px-4 py-3 font-semibold">Started</th>
                                    <th class="px-4 py-3 font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @foreach ($eventsNwbbcRuns as $run)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-4 font-semibold text-slate-950">
                                            <a href="{{ route('import.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="hover:text-sky-700">#{{ $run->id }}</a>
                                        </td>
                                        <td class="px-4 py-4 text-slate-700">{{ str($run->mode)->replace('-', ' ')->title() }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ number_format(count($run->summary['event_ids'] ?? [])) }}</td>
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
                                                <a href="{{ route('import.index') }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary">View details</a>
                                                @if (in_array($run->status, ['queued', 'running'], true))
                                                    <form method="POST" action="{{ route('import.pipedrive.runs.cancel', $run) }}" onsubmit="return confirm('Cancel events.nwbbc.com run #{{ $run->id }}?');">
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
                </div>
            @endif
        </div>

        <div class="crm-panel p-6 sm:p-8">
            <h3 class="text-xl font-semibold text-slate-950">Interest Cards Import</h3>
            <p class="mt-2 text-sm text-slate-500">Expected columns: Timestamp, Tour Group, First Name, Last Name, Gender, Date of Birth, HS Grad Year, Email, Phone, City, State, Zip, Church Name / City / State, Pastor Name, Interests, Majors of Interest, Interest Form Photo Link, Submitted By</p>

            <form method="POST" action="{{ route('import.preview') }}" enctype="multipart/form-data" class="mt-6 flex items-center gap-4">
                @csrf
                <input type="hidden" name="tab" value="interest-cards">
                <input type="file" name="csv_file" class="crm-input max-w-md" required>
                <button type="submit" class="crm-button-primary">Preview import</button>
            </form>

            @if (($preview['tab'] ?? null) === 'interest-cards')
                <div class="mt-8 space-y-6">
                    <div class="flex items-center justify-between">
                        <h4 class="text-lg font-semibold text-slate-950">Preview</h4>
                        <form method="POST" action="{{ route('import.process') }}">
                            @csrf
                            <input type="hidden" name="tab" value="interest-cards">
                            <button type="submit" class="crm-button-primary">Import cards</button>
                        </form>
                    </div>
                    <div class="overflow-hidden rounded-2xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 font-semibold">Row</th>
                                    <th class="px-4 py-3 font-semibold">Person</th>
                                    <th class="px-4 py-3 font-semibold">Church Match</th>
                                    <th class="px-4 py-3 font-semibold">Action</th>
                                    <th class="px-4 py-3 font-semibold">Origin</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @foreach ($preview['rows'] as $row)
                                    <tr>
                                        <td class="px-4 py-4 text-slate-700">{{ $row['row_number'] }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ $row['first_name'] }} {{ $row['last_name'] }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ $row['church']['name'] }}{{ $row['church']['matched_id'] ? ' (matched)' : ' (new)' }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ str($row['action'])->title() }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ str($row['origin'])->replace('_', ' ')->title() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if (($result['tab'] ?? null) === 'interest-cards')
                <div class="mt-8 rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-sm text-emerald-800">
                    <p class="font-semibold">Import complete</p>
                    <p class="mt-2">Created: {{ $result['created'] }} · Updated: {{ $result['updated'] }} · Skipped: {{ $result['skipped'] }}</p>
                </div>
            @endif
        </div>
    </div>

    @if ($hasActiveImportRun)
        <script>
            window.setTimeout(() => window.location.reload(), 8000);
        </script>
    @endif
</x-app-layout>
