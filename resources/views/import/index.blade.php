<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Data Import</h2>
            <p class="mt-2 text-sm text-slate-300">Import interest cards from CSV files or synchronize people and churches from Pipedrive.</p>
        </div>
    </x-slot>

    @php
        $hasActivePipedriveRun = $pipedriveRuns->contains(fn ($run) => in_array($run->status, ['queued', 'running'], true));
    @endphp

    <div class="crm-shell space-y-8">
        <div class="crm-panel p-6 sm:p-8">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h3 class="text-xl font-semibold text-slate-950">Pipedrive Import</h3>
                    <p class="mt-2 max-w-3xl text-sm text-slate-500">Synchronize Pipedrive organizations and people into NW Connect. This imports churches, people, roles, spouse links, and maps Pipedrive lead types into recruiting interest levels.</p>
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
                    <p class="mt-2 text-sm text-slate-500">Pipedrive lead types map into Aware, Engaged, Committed, and Not Interested.</p>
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
                                    <tr>
                                        <td class="px-4 py-4 text-slate-700">#{{ $run->id }}</td>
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
                                        <td class="px-4 py-4 text-slate-700">{{ $run->started_at?->format('M j, g:i A') ?? 'Queued' }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ $run->finished_at?->format('M j, g:i A') ?? 'Not finished' }}</td>
                                        <td class="px-4 py-4 text-slate-700">
                                            @if (in_array($run->status, ['queued', 'running'], true))
                                                <form method="POST" action="{{ route('import.pipedrive.runs.cancel', $run) }}" onsubmit="return confirm('Cancel Pipedrive run #{{ $run->id }}? A running import will stop at the next safe checkpoint.');">
                                                    @csrf
                                                    <button type="submit" class="crm-button-secondary border-rose-200 text-rose-700 hover:bg-rose-50">Cancel</button>
                                                </form>
                                            @else
                                                <span class="text-slate-400">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <td colspan="7" class="bg-slate-50 px-4 py-4">
                                            @if ($run->archive_path)
                                                <p class="mb-2 text-xs text-slate-500">Archive: <span class="font-mono">{{ $run->archive_path }}</span></p>
                                            @endif
                                            @php
                                                $progressPercentage = $run->progressPercentage();
                                            @endphp
                                            @if ($run->progress_message)
                                                <div class="mb-3 rounded-xl border border-slate-200 bg-white p-3">
                                                    <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                                        <p class="text-sm font-semibold text-slate-900">{{ $run->progress_message }}</p>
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
                                                </div>
                                            @endif
                                            @if ($run->error)
                                                <p class="mb-2 rounded-xl bg-rose-50 p-3 text-sm text-rose-800">{{ $run->error }}</p>
                                            @endif
                                            <pre class="max-h-72 overflow-auto rounded-2xl bg-slate-950 p-4 text-xs leading-5 text-slate-100">{{ $run->output ?: 'No output yet.' }}</pre>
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

    @if ($hasActivePipedriveRun)
        <script>
            window.setTimeout(() => window.location.reload(), 8000);
        </script>
    @endif
</x-app-layout>
