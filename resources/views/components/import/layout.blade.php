@props(['active'])

<div class="crm-shell">
    <div class="grid gap-6 lg:grid-cols-[16rem_1fr]">
        <aside class="crm-panel h-fit overflow-hidden">
            <div class="border-b border-slate-200 px-5 py-4">
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-sky-600">Import</p>
                <h3 class="mt-1 text-lg font-semibold text-slate-950">Data Sources</h3>
            </div>
            <nav class="space-y-1 p-3">
                <a href="{{ route('import.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'events-nwbbc',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'events-nwbbc',
                ])>
                    <x-lucide-calendar-sync class="h-4 w-4" />
                    <span>events.nwbbc.com</span>
                </a>
                <a href="{{ route('import.pipedrive.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'pipedrive',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'pipedrive',
                ])>
                    <x-lucide-cloud class="h-4 w-4" />
                    <span>Pipedrive</span>
                </a>
                <a href="{{ route('import.pipedrive.event-attendance.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'pipedrive-event-attendance',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'pipedrive-event-attendance',
                ])>
                    <x-lucide-calendar-check class="h-4 w-4" />
                    <span>Event Attendance</span>
                </a>
                <a href="{{ route('import.interest-cards.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'interest-cards',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'interest-cards',
                ])>
                    <x-lucide-file-spreadsheet class="h-4 w-4" />
                    <span>Interest Cards</span>
                </a>
                <a href="{{ route('import.coda-prospects.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'coda-prospects',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'coda-prospects',
                ])>
                    <x-lucide-table-properties class="h-4 w-4" />
                    <span>Coda Prospects</span>
                </a>
            </nav>
        </aside>

        <div class="min-w-0 space-y-6">
            {{ $slot }}
        </div>
    </div>
</div>
