<div id="campaign-member-modal" class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/45 p-4" onclick="if (event.target === this) this.replaceChildren()">
    <div class="w-full max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl"><header class="border-b border-slate-200 px-5 py-4"><p class="text-xs font-bold uppercase tracking-wide text-cyan-700">Log campaign call</p><h3 class="mt-1 text-xl font-semibold">{{ $member->person->full_name }}</h3></header>
        <form method="POST" action="{{ route('campaign-members.calls.store', $member) }}" hx-post="{{ route('campaign-members.calls.store', $member) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="space-y-4 p-5">@csrf
            <label class="block"><span class="text-sm font-semibold text-slate-700">Outcome</span><select name="outcome" class="crm-select mt-1" required>@foreach (App\Models\CampaignMember::CALL_OUTCOMES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
            <label class="block"><span class="text-sm font-semibold text-slate-700">Call date and time</span><input type="datetime-local" name="occurred_at" value="{{ App\Support\LocalDateTime::local(now())->format('Y-m-d\TH:i') }}" class="crm-input mt-1" required></label>
            <label class="block"><span class="text-sm font-semibold text-slate-700">Follow-up date and time</span><input type="datetime-local" name="follow_up_at" class="crm-input mt-1"></label>
            <div><span class="text-sm font-semibold text-slate-700">Call notes</span><x-markdown-editor id="campaign-call-body" name="body" :rows="4" placeholder="What was discussed?" /></div>
            <div class="flex justify-end gap-2"><button type="button" class="crm-button-secondary" onclick="document.getElementById('campaign-member-modal').replaceChildren()">Cancel</button><button class="crm-button-primary" type="submit"><x-lucide-phone class="h-4 w-4" /> Save call</button></div>
        </form>
    </div>
</div>
