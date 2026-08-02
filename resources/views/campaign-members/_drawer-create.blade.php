<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-xl" data-drawer-key="campaigns:{{ $campaign->id }}:members.create">
    <div class="sticky top-0 z-10 flex items-start justify-between border-b border-slate-200 bg-white px-5 py-4">
        <div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-600">{{ $campaign->name }}</p><h2 class="mt-1 text-xl font-semibold text-slate-950">Add members</h2><p class="mt-1 text-sm text-slate-500">Search for people and add them to this campaign.</p></div>
        <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close"><x-lucide-x class="h-4 w-4" /></button>
    </div>
    <form method="POST" action="{{ route('campaigns.members.store', $campaign) }}" x-data="campaignMemberPicker()" @search-select-multiple-selected="addPerson($event.detail)" class="space-y-5 p-5">
        @csrf
        <div>
            <x-person-search-select name="person_ids[]" label="People" :multiple="true" :required="true" :allow-empty="false" :min-chars="2" :autofocus="true" />
            <template x-for="person in selectedPeople" :key="person.value">
                <input type="hidden" name="person_ids[]" :value="person.value">
            </template>

            <div x-show="selectedPeople.length > 0" x-transition class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3" style="display: none;">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Selected people</p>
                    <span class="text-xs font-semibold text-slate-500" x-text="`${selectedPeople.length} selected`"></span>
                </div>
                <ul class="mt-2 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                    <template x-for="person in selectedPeople" :key="`selected-${person.value}`">
                        <li class="flex items-center justify-between gap-3 px-3 py-2.5 text-sm">
                            <span class="min-w-0 truncate font-medium text-slate-800" x-text="person.label"></span>
                            <button type="button" class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" @click="removePerson(person.value)" :aria-label="`Remove ${person.label}`">
                                <x-lucide-x class="h-4 w-4" />
                            </button>
                        </li>
                    </template>
                </ul>
            </div>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="block"><span class="text-sm font-semibold text-slate-700">Initial stage</span><select name="stage_id" class="crm-select mt-1" required>@foreach ($campaign->stages->where('is_active', true) as $stage)<option value="{{ $stage->id }}">{{ $stage->name }}</option>@endforeach</select></label>
            <label class="block"><span class="text-sm font-semibold text-slate-700">Caller</span><select name="assignee_id" class="crm-select mt-1"><option value="">Unassigned</option>@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}">{{ $assignee->name }}</option>@endforeach</select></label>
        </div>
        <div class="flex justify-end gap-2 border-t border-slate-200 pt-4"><button type="button" class="crm-button-secondary" onclick="window.crmDrawers?.closeRecordDrawer()">Cancel</button><button class="crm-button-primary disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="selectedPeople.length === 0"><x-lucide-user-plus class="h-4 w-4" /> Add members</button></div>
    </form>
</aside>
