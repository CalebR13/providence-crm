<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-xl" data-drawer-key="campaigns:{{ $campaign->id }}:members.create">
    <div class="sticky top-0 z-10 flex items-start justify-between border-b border-slate-200 bg-white px-5 py-4">
        <div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-600">{{ $campaign->name }}</p><h2 class="mt-1 text-xl font-semibold text-slate-950">Add people</h2><p class="mt-1 text-sm text-slate-500">Choose up to five people with a common initial stage and caller.</p></div>
        <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close"><x-lucide-x class="h-4 w-4" /></button>
    </div>
    <form method="POST" action="{{ route('campaigns.members.store', $campaign) }}" class="space-y-5 p-5">
        @csrf
        <div class="space-y-3">
            @for ($slot = 0; $slot < 5; $slot++)
                <x-person-search-select name="person_ids[]" label="{{ $slot === 0 ? 'Person' : 'Another person (optional)' }}" :required="$slot === 0" :allow-empty="$slot !== 0" :min-chars="2" />
            @endfor
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="block"><span class="text-sm font-semibold text-slate-700">Initial stage</span><select name="stage_id" class="crm-select mt-1" required>@foreach ($campaign->stages->where('is_active', true) as $stage)<option value="{{ $stage->id }}">{{ $stage->name }}</option>@endforeach</select></label>
            <label class="block"><span class="text-sm font-semibold text-slate-700">Caller</span><select name="assignee_id" class="crm-select mt-1"><option value="">Unassigned</option>@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}">{{ $assignee->name }}</option>@endforeach</select></label>
        </div>
        <div class="flex justify-end gap-2 border-t border-slate-200 pt-4"><button type="button" class="crm-button-secondary" onclick="window.crmDrawers?.closeRecordDrawer()">Cancel</button><button class="crm-button-primary" type="submit"><x-lucide-user-plus class="h-4 w-4" /> Add people</button></div>
    </form>
</aside>
