<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Data Import</h2>
            <p class="mt-2 text-sm text-slate-300">Import interest cards from CSV files or synchronize people and churches from Pipedrive.</p>
        </div>
    </x-slot>

    <div class="crm-shell space-y-8">
        <div class="crm-panel p-6 sm:p-8">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h3 class="text-xl font-semibold text-slate-950">Pipedrive Import</h3>
                    <p class="mt-2 max-w-3xl text-sm text-slate-500">Synchronize Pipedrive organizations and people into Providence CRM. This imports churches, people, roles, spouse links, and maps Pipedrive lead types into recruiting interest levels.</p>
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
                    <p class="mt-1">Add the key to the environment and reload config before running this import.</p>
                </div>
            @endif

            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <form method="POST" action="{{ route('import.pipedrive.dry-run') }}">
                    @csrf
                    <button type="submit" class="crm-button-secondary" @disabled(! $pipedriveConfigured)>Run dry run</button>
                </form>
                <form method="POST" action="{{ route('import.pipedrive.process') }}" onsubmit="return confirm('Import from Pipedrive now? This will create and update CRM records.');">
                    @csrf
                    <button type="submit" class="crm-button-primary" @disabled(! $pipedriveConfigured)>Import from Pipedrive</button>
                </form>
            </div>

            @if (($result['tab'] ?? null) === 'pipedrive')
                <div @class([
                    'mt-8 rounded-2xl border p-6 text-sm',
                    'border-emerald-200 bg-emerald-50 text-emerald-900' => ($result['status'] ?? null) === 'success' && ($result['mode'] ?? null) === 'import',
                    'border-sky-200 bg-sky-50 text-sky-900' => ($result['status'] ?? null) === 'success' && ($result['mode'] ?? null) === 'dry-run',
                    'border-rose-200 bg-rose-50 text-rose-900' => ($result['status'] ?? null) === 'error',
                ])>
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="font-semibold">{{ ($result['mode'] ?? null) === 'dry-run' ? 'Pipedrive dry run complete' : 'Pipedrive import complete' }}</p>
                            <p class="mt-1">Status: {{ str($result['status'] ?? 'unknown')->title() }}{{ isset($result['exit_code']) ? ' · Exit code: '.$result['exit_code'] : '' }}</p>
                        </div>
                    </div>
                    <pre class="mt-4 max-h-96 overflow-auto rounded-2xl bg-slate-950 p-4 text-xs leading-5 text-slate-100">{{ $result['output'] ?? 'No output captured.' }}</pre>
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
</x-app-layout>
