@php
    $compact = $compact ?? false;
    $nestedScroll = $nestedScroll ?? true;
@endphp
<section id="person-drawer-notes-card" class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm shadow-slate-950/5" @if ($oob ?? false) hx-swap-oob="outerHTML" @endif>
    <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 text-amber-700 ring-1 ring-amber-100"><x-lucide-file-text class="h-4 w-4" /></span>
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">{{ $heading ?? 'Notes' }}</p>
                <p class="text-xs text-slate-500">{{ $description ?? 'Background details and internal context.' }}</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            @if ($noteItems->count() > 1)
                <span class="crm-chip">{{ $noteItems->count() }}</span>
            @endif
            @can(App\Support\PermissionCatalog::PEOPLE_EDIT)
            <button type="button" hx-get="{{ route('people.notes.modal.create', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-amber-500 text-white shadow-sm shadow-amber-900/20 transition hover:bg-amber-600" aria-label="Add note" title="Add note">
                <x-lucide-plus class="h-4 w-4" />
            </button>
            @endcan
        </div>
    </div>

    <div @class(['mt-3 space-y-2', 'max-h-64 overflow-y-auto pr-1' => $nestedScroll])>
        @php($currentUser = auth()->user())
        @forelse ($noteItems as $item)
            <article @class(['group rounded-xl border border-amber-100/80 bg-white transition hover:border-amber-200 hover:bg-amber-50/30', 'px-2.5 py-2' => $compact, 'px-2.5 py-2.5' => ! $compact])>
                @php($canManage = $currentUser && $currentUser->can(App\Support\PermissionCatalog::PEOPLE_EDIT) && $item['id'] && ((int) $item['created_by'] === $currentUser->id || $currentUser->can(App\Support\PermissionCatalog::NOTES_MANAGE_ALL)))
                @php($dateLabel = $item['occurred_at_date'] ?? null)
                @php($yearLabel = $item['occurred_at_year'] ?? null)
                @php($timestampLabel = $item['occurred_at_full'] ?? $item['occurred_at_display'] ?? null)
                @php($authorLabel = $item['actor_label'] ?? null)
                <div class="flex items-start gap-2.5">
                    <div @class(['w-16 shrink-0 rounded-lg border border-amber-100 bg-amber-50/60 px-1.5 py-2 text-center shadow-sm shadow-amber-950/5', 'hidden' => $compact]) title="{{ $timestampLabel ?? 'Undated' }}">
                        @if ($dateLabel)
                            <p class="text-base font-bold uppercase leading-none tracking-tight text-amber-950">{{ $dateLabel }}</p>
                            @if ($yearLabel)
                                <p class="mt-1 text-[10px] font-semibold leading-none tracking-[0.12em] text-amber-700">{{ $yearLabel }}</p>
                            @endif
                        @else
                            <p class="text-[10px] font-semibold uppercase leading-none tracking-[0.08em] text-slate-400">Undated</p>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <x-markdown-render :content="$item['body']" :format="$item['format'] ?? 'markdown'" class="text-sm leading-5 text-slate-700 [&_li]:my-0.5 [&_ol]:my-1 [&_p]:my-0 [&_ul]:my-1" />
                                @if ($authorLabel || $timestampLabel)
                                    <div class="mt-2 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] font-medium leading-4 text-slate-500">
                                        @if ($authorLabel)
                                            <span>{{ $authorLabel }}</span>
                                        @endif
                                        @if ($authorLabel && $timestampLabel)
                                            <span aria-hidden="true">&middot;</span>
                                        @endif
                                        @if ($timestampLabel)
                                            <span>{{ $timestampLabel }}</span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                            @if ($canManage)
                                <div class="flex shrink-0 items-center gap-1 opacity-100 transition sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100">
                                    <button type="button" hx-get="{{ route('people.notes.modal.edit', [$person, $item['id']]) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-400 transition hover:border-amber-200 hover:text-slate-950 focus:border-amber-200 focus:text-slate-950 focus:outline-none" aria-label="Edit note" title="Edit note">
                                        <x-lucide-pencil class="h-3.5 w-3.5" />
                                    </button>
                                    <button type="button" hx-delete="{{ route('people.notes.destroy', [$person, $item['id']]) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" hx-confirm="Delete this note?" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-400 transition hover:border-rose-200 hover:text-rose-600 focus:border-rose-200 focus:text-rose-600 focus:outline-none" aria-label="Delete note" title="Delete note">
                                        <x-lucide-trash-2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 px-4 py-5 text-center text-sm text-slate-500">No notes yet. Add background details or internal context.</div>
        @endforelse
    </div>
</section>
