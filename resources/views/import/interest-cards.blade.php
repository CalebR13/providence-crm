<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Data Import</h2>
            <p class="mt-2 text-sm text-slate-300">Preview and import interest card CSV files.</p>
        </div>
    </x-slot>

    <x-import.layout active="interest-cards">
        <section class="crm-panel p-6 sm:p-8">
            <h3 class="text-xl font-semibold text-slate-950">Interest Cards Import</h3>
            <p class="mt-2 max-w-3xl text-sm text-slate-500">Upload a CSV, review the matched people and churches, then import the previewed rows.</p>

            <form method="POST" action="{{ route('import.preview') }}" enctype="multipart/form-data" class="mt-6 rounded-2xl border border-slate-200 bg-slate-50 p-5">
                @csrf
                <input type="hidden" name="tab" value="interest-cards">
                <label for="interest_cards_csv" class="text-sm font-semibold text-slate-950">CSV file</label>
                <p class="mt-1 text-sm text-slate-500">Expected columns include first name, last name, contact details, church, pastor, interests, and submitted by.</p>
                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center">
                    <input id="interest_cards_csv" type="file" name="csv_file" class="crm-input max-w-md" required>
                    <button type="submit" class="crm-button-primary">Preview import</button>
                </div>
            </form>

            @if (($result['tab'] ?? null) === 'interest-cards')
                <div class="mt-8 rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-sm text-emerald-800">
                    <p class="font-semibold">Import complete</p>
                    <p class="mt-2">Created: {{ $result['created'] }} · Updated: {{ $result['updated'] }} · Skipped: {{ $result['skipped'] }}</p>
                </div>
            @endif
        </section>

        @if (($preview['tab'] ?? null) === 'interest-cards')
            <section class="crm-panel p-6 sm:p-8">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-950">Preview</h3>
                        <p class="mt-1 text-sm text-slate-500">Review these rows before importing.</p>
                    </div>
                    <form method="POST" action="{{ route('import.process') }}">
                        @csrf
                        <input type="hidden" name="tab" value="interest-cards">
                        <button type="submit" class="crm-button-primary">Import cards</button>
                    </form>
                </div>
                <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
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
            </section>
        @endif
    </x-import.layout>
</x-app-layout>
