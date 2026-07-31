<div id="campaign-member-modal" class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/45 p-4" onclick="if (event.target === this) this.replaceChildren()">
    <div class="w-full max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl"><header class="border-b border-slate-200 px-5 py-4"><p class="text-xs font-bold uppercase tracking-wide text-violet-700">Internal campaign note</p><h3 class="mt-1 text-xl font-semibold">{{ $member->person->full_name }}</h3><p class="mt-1 text-sm text-slate-500">Notes do not count as calls or contact.</p></header>
        <form method="POST" action="{{ route('campaign-members.notes.store', $member) }}" hx-post="{{ route('campaign-members.notes.store', $member) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="space-y-4 p-5">@csrf
            <x-markdown-editor id="campaign-note-body" name="body" :required="true" :rows="5" placeholder="Add internal context..." />
            <div class="flex justify-end gap-2"><button type="button" class="crm-button-secondary" onclick="document.getElementById('campaign-member-modal').replaceChildren()">Cancel</button><button class="crm-button-primary" type="submit"><x-lucide-notebook-pen class="h-4 w-4" /> Save note</button></div>
        </form>
    </div>
</div>
