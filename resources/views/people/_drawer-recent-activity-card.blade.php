<section id="person-drawer-recent-activity-card" class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm shadow-slate-950/5" @if ($oob ?? false) hx-swap-oob="outerHTML" @endif>
    <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100"><x-lucide-activity class="h-4 w-4" /></span>
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Recent Activity</p>
                <p class="text-xs text-slate-500">Communications, meetings, and other activity.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            @if ($recentActivityItems->count() > 1)
                <span class="crm-chip">{{ $recentActivityItems->count() }}</span>
            @endif
            <button type="button" hx-get="{{ route('people.activities.modal.create', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-emerald-600 text-white shadow-sm shadow-emerald-900/20 transition hover:bg-emerald-700" aria-label="Add activity" title="Add activity">
                <x-lucide-plus class="h-4 w-4" />
            </button>
        </div>
    </div>

    <div class="mt-3 max-h-72 space-y-2 overflow-y-auto pr-1">
        @php($currentUser = auth()->user())
        @forelse ($recentActivityItems as $item)
            <article class="group rounded-xl border border-slate-200/70 bg-slate-50/70 px-2.5 py-2.5 transition hover:border-slate-300 hover:bg-slate-50">
                @php($canManage = $currentUser && $item['type'] === 'activity' && $item['id'] && ((int) $item['created_by'] === $currentUser->id || $currentUser->hasRole('system_admin')))
                @php($dateLabel = $item['occurred_at_date'] ?? null)
                @php($timeLabel = $item['occurred_at_time'] ?? null)
                @php($contextLabel = $item['type'] === 'activity' ? ($item['activity_label'] ?? null) : ($item['meta'] ?? null))
                <div class="flex items-start gap-2.5">
                    <div class="w-14 shrink-0 rounded-lg border border-slate-200 bg-white px-1.5 py-1.5 text-center shadow-sm shadow-slate-950/5" title="{{ $item['occurred_at_display'] ?? 'Undated' }}">
                        @if ($dateLabel)
                            <p class="text-[11px] font-semibold uppercase leading-none tracking-[0.08em] text-slate-600">{{ $dateLabel }}</p>
                            @if ($timeLabel)
                                <p class="mt-1 text-[10px] font-medium leading-none tabular-nums text-slate-400">{{ $timeLabel }}</p>
                            @endif
                        @else
                            <p class="text-[10px] font-semibold uppercase leading-none tracking-[0.08em] text-slate-400">Undated</p>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold leading-5 text-slate-950">{{ $item['label'] }}</p>
                                @if ($contextLabel || ($item['actor_label'] ?? null))
                                    <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] font-medium leading-4 text-slate-500">
                                        @if ($contextLabel)
                                            <span>{{ $contextLabel }}</span>
                                        @endif
                                        @if ($item['actor_label'] ?? null)
                                            <span class="inline-flex items-center gap-1 text-slate-500"><x-lucide-user class="h-3 w-3 text-slate-400" />{{ $item['actor_label'] }}</span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                            @if ($canManage)
                                <div class="flex shrink-0 items-center gap-1 opacity-100 transition sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100">
                                    <button type="button" hx-get="{{ route('people.activities.modal.edit', [$person, $item['id']]) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-400 transition hover:border-slate-300 hover:text-slate-950 focus:border-slate-300 focus:text-slate-950 focus:outline-none" aria-label="Edit activity" title="Edit activity">
                                        <x-lucide-pencil class="h-3.5 w-3.5" />
                                    </button>
                                    <button type="button" hx-delete="{{ route('activities.destroy', $item['id']) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" hx-confirm="Delete this activity?" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-400 transition hover:border-rose-200 hover:text-rose-600 focus:border-rose-200 focus:text-rose-600 focus:outline-none" aria-label="Delete activity" title="Delete activity">
                                        <x-lucide-trash-2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            @endif
                        </div>
                        @if ($item['body'])
                            <x-markdown-render :content="$item['body']" :format="$item['format'] ?? 'markdown'" class="mt-1.5 text-sm leading-5 text-slate-700 [&_li]:my-0.5 [&_ol]:my-1 [&_p]:my-1 [&_ul]:my-1" />
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 px-4 py-5 text-center text-sm text-slate-500">No activity yet. Add communication, meetings, or other activity.</div>
        @endforelse
    </div>
</section>
