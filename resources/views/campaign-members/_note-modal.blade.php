<div id="campaign-member-modal">
    <div class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/45 p-3 sm:p-4" onclick="if (event.target === this) document.getElementById('campaign-member-modal')?.replaceChildren()">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <header class="flex items-start justify-between gap-4 border-b border-slate-200 bg-slate-50/80 px-5 py-4">
                <div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-violet-700">Internal campaign note</p><h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $member->person->full_name }}</h3><p class="mt-1 text-xs text-slate-500">Notes do not count as calls or contact.</p></div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('campaign-member-modal')?.replaceChildren()" aria-label="Close campaign note form"><x-lucide-x class="h-4 w-4" /></button>
            </header>
            <form method="POST" action="{{ route('campaign-members.notes.store', $member) }}" hx-post="{{ route('campaign-members.notes.store', $member) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="max-h-[calc(92vh-5rem)] overflow-y-auto">@csrf
                <div class="p-5"><x-markdown-editor id="campaign-note-body" name="body" :required="true" :rows="5" placeholder="Add internal context..." /></div>
                <div class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white/95 px-5 py-4 backdrop-blur"><button type="button" class="crm-button-secondary" onclick="document.getElementById('campaign-member-modal').replaceChildren()">Cancel</button><button class="crm-button-primary gap-2" type="submit"><x-lucide-notebook-pen class="h-4 w-4" /> Save note</button></div>
            </form>
        </div>
    </div>
</div>
