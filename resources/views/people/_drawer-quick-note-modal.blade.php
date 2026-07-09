<div id="person-drawer-modal">
    @php
        $isEditing = $isEditing ?? false;
        $note = $note ?? null;
        $formAction = $isEditing ? route('people.notes.update', [$person, $note]) : route('people.notes.store', $person);
    @endphp
    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/40 p-4" onclick="if (event.target === this) document.getElementById('person-drawer-modal')?.replaceChildren()">
        <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">{{ $isEditing ? 'Edit Note' : 'Add Note' }}</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $person->full_name }}</h3>
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" aria-label="Close note form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form method="POST" action="{{ $formAction }}" @if ($isEditing) hx-patch="{{ $formAction }}" @else hx-post="{{ $formAction }}" @endif hx-target="#person-drawer-modal" hx-swap="outerHTML" class="space-y-4 p-5">
                @csrf
                @if ($isEditing)
                    @method('PATCH')
                @endif
                <div>
                    <x-input-label for="quick-note-body" :value="'Note'" />
                    <x-markdown-editor id="quick-note-body" name="body" :value="old('body', $note?->body)" :required="true" :autofocus="true" :rows="5" placeholder="Write a note..." />
                    <x-input-error :messages="$errors->get('body')" class="mt-2" />
                </div>

                <div class="flex items-center justify-end gap-2">
                    <button type="button" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" class="crm-button-secondary">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2">
                        @if ($isEditing)
                            <x-lucide-save class="h-4 w-4" /> Save note
                        @else
                            <x-lucide-plus class="h-4 w-4" /> Add note
                        @endif
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
