<x-app-layout>
    <x-slot name="header"><div><h2 class="text-3xl font-semibold text-white">Data Import</h2><p class="mt-2 text-sm text-slate-300">Reconcile Old Paths prospect rows into a Bridge campaign.</p></div></x-slot>
    <x-import.layout active="coda-prospects">
        <x-flash-message />
        <section class="crm-panel p-6 sm:p-8">
            <div class="flex items-start justify-between gap-4"><div><h3 class="text-xl font-semibold text-slate-950">Coda Prospect Import</h3><p class="mt-2 max-w-3xl text-sm text-slate-500">Every import starts with a pinned dry-run snapshot. Review its identity decisions, then import that exact source from the run drawer.</p></div><span @class(['rounded-full px-3 py-1 text-xs font-semibold uppercase', 'bg-emerald-100 text-emerald-700' => $codaConfigured, 'bg-amber-100 text-amber-800' => !$codaConfigured])>{{ $codaConfigured ? 'Coda API configured' : 'Fixture only' }}</span></div>
            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Only use a rotated, scoped Coda credential. The credential exposed during planning must never be reused.</div>
            <form method="POST" enctype="multipart/form-data" class="mt-6 grid gap-4 md:grid-cols-2">@csrf
                <label class="block"><span class="text-sm font-semibold text-slate-700">Campaign</span><select name="campaign_id" class="crm-select mt-1" required><option value="">Choose campaign</option>@foreach ($campaignOptions as $campaign)<option value="{{ $campaign->id }}">{{ $campaign->name }} ({{ $campaign->status }})</option>@endforeach</select></label>
                <label class="block"><span class="text-sm font-semibold text-slate-700">Safe fixture (JSON/CSV)</span><input type="file" name="source_file" accept=".json,.csv,.txt" class="crm-input mt-1"><span class="mt-1 block text-xs text-slate-500">Leave blank only when the rotated API credential is configured.</span></label>
                <div class="flex gap-2 md:col-span-2"><button formaction="{{ route('import.coda-prospects.dry-run') }}" class="crm-button-primary" type="submit">Create dry-run snapshot</button></div>
            </form>
        </section>
        <section class="crm-panel p-6 sm:p-8"><h3 class="text-lg font-semibold text-slate-950">Recent Coda Runs</h3><div class="mt-4 space-y-2">@forelse ($codaRuns as $run)<a href="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-get="{{ route('import.pipedrive.runs.drawer', $run) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link class="flex items-center justify-between rounded-xl border border-slate-200 p-3 hover:bg-slate-50"><span><strong>Run #{{ $run->id }}</strong> · {{ str($run->mode)->headline() }} · {{ str($run->status)->headline() }}</span><span class="text-xs text-slate-500">{{ $run->pending_review_items_count }} pending review</span></a>@empty<p class="text-sm text-slate-500">No Coda runs yet.</p>@endforelse</div></section>
    </x-import.layout>
</x-app-layout>
