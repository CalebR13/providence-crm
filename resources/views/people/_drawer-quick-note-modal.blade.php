<div id="person-drawer-modal">
    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/40 p-4" onclick="if (event.target === this) document.getElementById('person-drawer-modal')?.replaceChildren()">
        <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Add Note</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $person->full_name }}</h3>
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" aria-label="Close note form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form method="POST" action="{{ route('people.notes.store', $person) }}" hx-post="{{ route('people.notes.store', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="space-y-4 p-5">
                @csrf
                <div>
                    <x-input-label for="quick-note-body" :value="'Note'" />
                    <textarea id="quick-note-body" name="body" rows="5" class="crm-textarea" required autofocus>{{ old('body') }}</textarea>
                    <x-input-error :messages="$errors->get('body')" class="mt-2" />
                </div>

                <div class="flex items-center justify-end gap-2">
                    <button type="button" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" class="crm-button-secondary">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2"><x-lucide-plus class="h-4 w-4" /> Add note</button>
                </div>
            </form>
        </div>
    </div>
</div>
