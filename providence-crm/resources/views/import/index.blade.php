<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">CSV Import</h2>
            <p class="mt-2 text-sm text-slate-300">Preview and import interest cards or church evaluations from Google Sheets exports.</p>
        </div>
    </x-slot>

    <div class="crm-shell space-y-8" x-data="{ tab: '{{ $activeTab }}' }">
        <div class="flex gap-3">
            <button @click="tab = 'interest-cards'" :class="tab === 'interest-cards' ? 'bg-slate-950 text-white' : 'bg-white text-slate-700'" class="rounded-full px-4 py-2 text-sm font-semibold shadow">Interest Cards</button>
            <button @click="tab = 'church-evaluations'" :class="tab === 'church-evaluations' ? 'bg-slate-950 text-white' : 'bg-white text-slate-700'" class="rounded-full px-4 py-2 text-sm font-semibold shadow">Church Evaluations</button>
        </div>

        <div class="crm-panel p-6 sm:p-8" x-show="tab === 'interest-cards'">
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

        <div class="crm-panel p-6 sm:p-8" x-show="tab === 'church-evaluations'">
            <h3 class="text-xl font-semibold text-slate-950">Church Evaluations Import</h3>
            <p class="mt-2 text-sm text-slate-500">Expected columns: Timestamp, Tour Group, Visit Date, Church Name / City / State, Pastor Name, Teenagers in Attendance, PBC Connections, PBC Connection Details, Other Bible College Connections, Provided by Church, Soul-Winning Rating, Differences from Standards, Notes for Future Visits, Recommend Returning, Submitted By</p>

            <form method="POST" action="{{ route('import.preview') }}" enctype="multipart/form-data" class="mt-6 flex items-center gap-4">
                @csrf
                <input type="hidden" name="tab" value="church-evaluations">
                <input type="file" name="csv_file" class="crm-input max-w-md" required>
                <button type="submit" class="crm-button-primary">Preview import</button>
            </form>

            @if (($preview['tab'] ?? null) === 'church-evaluations')
                <div class="mt-8 space-y-6">
                    <div class="flex items-center justify-between">
                        <h4 class="text-lg font-semibold text-slate-950">Preview</h4>
                        <form method="POST" action="{{ route('import.process') }}">
                            @csrf
                            <input type="hidden" name="tab" value="church-evaluations">
                            <button type="submit" class="crm-button-primary">Import evaluations</button>
                        </form>
                    </div>
                    <div class="overflow-hidden rounded-2xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 font-semibold">Row</th>
                                    <th class="px-4 py-3 font-semibold">Visit Date</th>
                                    <th class="px-4 py-3 font-semibold">Church Match</th>
                                    <th class="px-4 py-3 font-semibold">Action</th>
                                    <th class="px-4 py-3 font-semibold">Provided By Church</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @foreach ($preview['rows'] as $row)
                                    <tr>
                                        <td class="px-4 py-4 text-slate-700">{{ $row['row_number'] }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ $row['visit_date'] }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ $row['church']['name'] }}{{ $row['church']['matched_id'] ? ' (matched)' : ' (new)' }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ str($row['action'])->title() }}</td>
                                        <td class="px-4 py-4 text-slate-700">{{ collect($row['provided_by_church'])->join(', ') ?: 'N/A' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if (($result['tab'] ?? null) === 'church-evaluations')
                <div class="mt-8 rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-sm text-emerald-800">
                    <p class="font-semibold">Import complete</p>
                    <p class="mt-2">Created: {{ $result['created'] }} · Updated: {{ $result['updated'] }} · Skipped: {{ $result['skipped'] }}</p>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
