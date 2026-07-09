<section id="person-drawer-notes-card" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5" @if ($oob ?? false) hx-swap-oob="outerHTML" @endif>
    <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-700 ring-1 ring-amber-100"><x-lucide-sticky-note class="h-4 w-4" /></span>
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Notes</p>
                <p class="text-xs text-slate-500">Recent authored notes and legacy context.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="crm-chip">{{ $noteItems->count() }}</span>
            <button type="button" hx-get="{{ route('people.notes.modal.create', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-amber-500 text-white shadow-sm shadow-amber-900/20 transition hover:bg-amber-600" aria-label="Add note" title="Add note">
                <x-lucide-plus class="h-4 w-4" />
            </button>
        </div>
    </div>

    <div class="mt-4 max-h-64 space-y-3 overflow-y-auto pr-1">
        @php($currentUser = auth()->user())
        @forelse ($noteItems as $item)
            <article class="rounded-xl border border-amber-100 bg-amber-50/50 px-3 py-3">
                @php($canManage = $currentUser && $item['id'] && ((int) $item['created_by'] === $currentUser->id || $currentUser->hasRole('system_admin')))
                <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                    <p class="font-semibold text-slate-950">{{ $item['label'] }}</p>
                    <div class="flex items-center gap-2 sm:justify-end">
                        <p class="text-xs font-medium text-slate-500">{{ $item['occurred_at_display'] ?? 'Undated' }}</p>
                        @if ($canManage)
                            <div class="flex items-center gap-1">
                                <button type="button" hx-get="{{ route('people.notes.modal.edit', [$person, $item['id']]) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-amber-200 bg-white text-slate-500 transition hover:border-amber-300 hover:text-slate-950" aria-label="Edit note" title="Edit note">
                                    <x-lucide-pencil class="h-3.5 w-3.5" />
                                </button>
                                <button type="button" hx-delete="{{ route('people.notes.destroy', [$person, $item['id']]) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" hx-confirm="Delete this note?" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-rose-200 bg-white text-rose-500 transition hover:border-rose-300 hover:text-rose-700" aria-label="Delete note" title="Delete note">
                                    <x-lucide-trash-2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        @endif
                    </div>
                </div>
                @if ($item['meta'])
                    <p class="mt-1 text-xs font-medium uppercase tracking-[0.12em] text-amber-700/70">{{ $item['meta'] }}</p>
                @endif
                <x-markdown-render :content="$item['body']" :format="$item['format'] ?? 'markdown'" class="mt-2 text-sm leading-6 text-slate-700" />
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">No notes yet.</div>
        @endforelse
    </div>
</section>
