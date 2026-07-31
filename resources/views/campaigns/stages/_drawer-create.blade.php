<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-xl"><div class="border-b border-slate-200 px-5 py-4"><div class="flex justify-between gap-4"><div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Campaign stage</p><h3 class="text-xl font-semibold text-slate-950">Add stage</h3></div><button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()"><x-lucide-x class="h-4 w-4" /></button></div></div>
<form method="POST" action="{{ route('campaigns.stages.store', $campaign) }}" hx-post="{{ route('campaigns.stages.store', $campaign) }}" hx-target="#campaign-stage-rows" hx-swap="beforeend" class="space-y-5 p-5">@csrf
    <label class="block"><span class="text-sm font-semibold text-slate-700">Name</span><input name="name" class="crm-input mt-1" required autofocus></label>
    <label class="block"><span class="text-sm font-semibold text-slate-700">Key optional</span><input name="key" class="crm-input mt-1" placeholder="generated_from_name"></label>
    <label class="block"><span class="text-sm font-semibold text-slate-700">Reporting category</span><input name="reporting_category" class="crm-input mt-1"></label>
    <label class="flex items-center gap-2 text-sm font-semibold text-slate-700"><input type="checkbox" name="is_terminal" value="1"> Terminal stage</label>
    <div class="flex justify-end gap-3"><button type="button" class="crm-button-secondary" onclick="window.crmDrawers?.closeRecordDrawer()">Cancel</button><button class="crm-button-primary">Add stage</button></div>
</form></aside>
