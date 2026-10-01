@php
    $stagesByCampaign = $sourceCampaigns->mapWithKeys(fn ($source) => [
        $source->id => $source->stages->map(fn ($stage) => [
            'id' => $stage->id,
            'name' => $stage->name,
            'key' => $stage->key,
        ])->values(),
    ]);
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl"><div class="border-b border-slate-200 px-5 py-4"><div class="flex justify-between gap-4"><div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Campaigns</p><h3 class="text-xl font-semibold text-slate-950">Create campaign</h3><p class="mt-1 text-sm text-slate-500">A standard calling pipeline will be created automatically.</p></div><button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()"><x-lucide-x class="h-4 w-4" /></button></div></div>
<form method="POST" action="{{ route('campaigns.store') }}" hx-post="{{ route('campaigns.store') }}" hx-target="#record-drawer" class="grid gap-4 p-5 sm:grid-cols-2" x-data="{ sourceCampaignId: '', copyCallerAssignments: false, excludedStageIds: [], stagesByCampaign: {{ Js::from($stagesByCampaign) }}, sourceChanged() { this.excludedStageIds = (this.stagesByCampaign[this.sourceCampaignId] || []).filter(stage => stage.key === 'do_not_call').map(stage => stage.id); if (! this.sourceCampaignId) this.copyCallerAssignments = false } }">@csrf
    <label class="block sm:col-span-2"><span class="text-sm font-semibold text-slate-700">Name</span><input name="name" class="crm-input mt-1" required autofocus></label>
    <label class="block"><span class="text-sm font-semibold text-slate-700">Status</span><select name="status" class="crm-select mt-1">@foreach (App\Models\Campaign::STATUSES as $status)<option value="{{ $status }}" @selected($campaign->status === $status)>{{ str($status)->headline() }}</option>@endforeach</select></label>
    <label class="block"><span class="text-sm font-semibold text-slate-700">Linked event year</span><select name="event_year_id" class="crm-select mt-1"><option value="">None</option>@foreach ($eventYears as $eventYear)<option value="{{ $eventYear->id }}">{{ $eventYear->display_name }}</option>@endforeach</select><span class="mt-1 block text-xs text-slate-500">Registrations from this event move existing campaign members to Registered.</span></label>
    <label class="block sm:col-span-2"><span class="text-sm font-semibold text-slate-700">Purpose</span><textarea name="purpose" rows="3" class="crm-textarea mt-1"></textarea></label>

    <div class="sm:col-span-2 rounded-2xl border border-slate-200 bg-slate-50 p-4">
        <label class="block"><span class="text-sm font-semibold text-slate-700">Import people from an existing campaign</span><select name="source_campaign_id" x-model="sourceCampaignId" @change="sourceChanged()" class="crm-select mt-1"><option value="">Do not import people</option>@foreach ($sourceCampaigns as $source)<option value="{{ $source->id }}">{{ $source->name }} ({{ str($source->status)->headline() }})</option>@endforeach</select></label>
        <p class="mt-2 text-xs leading-5 text-slate-500">Imported people start at Not contacted. Calls, notes, history, and prior campaign stages are not copied.</p>
        <div x-show="sourceCampaignId" x-cloak class="mt-4">
            <label class="mb-4 flex cursor-pointer items-center gap-2 text-sm font-semibold text-slate-700">
                <input type="checkbox" name="copy_caller_assignments" value="1" x-model="copyCallerAssignments" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                <span>Copy caller assignments too</span>
            </label>
            <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-500">Do not import people in these stages</p>
            <div class="mt-2 max-h-56 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                <template x-for="stage in (stagesByCampaign[sourceCampaignId] || [])" :key="stage.id">
                    <label class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50">
                        <input type="checkbox" name="excluded_stage_ids[]" :value="stage.id" x-model.number="excludedStageIds" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <span x-text="stage.name"></span>
                    </label>
                </template>
            </div>
            <p class="mt-2 text-xs text-slate-500">Do not call is excluded by default.</p>
        </div>
    </div>
    <div class="sm:col-span-2 flex justify-end gap-3"><button type="button" class="crm-button-secondary" onclick="window.crmDrawers?.closeRecordDrawer()">Cancel</button><button class="crm-button-primary">Create campaign</button></div>
</form></aside>
