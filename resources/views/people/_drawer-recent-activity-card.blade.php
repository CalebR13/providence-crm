<section id="person-drawer-recent-activity-card" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5" @if ($oob ?? false) hx-swap-oob="outerHTML" @endif>
    <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100"><x-lucide-activity class="h-4 w-4" /></span>
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Recent Activity</p>
                <p class="text-xs text-slate-500">Latest outreach and event signals.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="crm-chip">{{ $recentActivityItems->count() }}</span>
            <button type="button" hx-get="{{ route('people.activities.modal.create', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-emerald-600 text-white shadow-sm shadow-emerald-900/20 transition hover:bg-emerald-700" aria-label="Add activity" title="Add activity">
                <x-lucide-plus class="h-4 w-4" />
            </button>
        </div>
    </div>

    <div class="mt-4 max-h-72 space-y-3 overflow-y-auto pr-1">
        @php($currentUser = auth()->user())
        @forelse ($recentActivityItems as $item)
            <article class="rounded-xl border border-slate-100 bg-slate-50 px-3 py-3">
                @php($canManage = $currentUser && $item['type'] === 'activity' && $item['id'] && ((int) $item['created_by'] === $currentUser->id || $currentUser->hasRole('system_admin')))
                <div class="flex items-start gap-3">
                    <span class="mt-0.5 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-slate-500 ring-1 ring-slate-200">
                        @if ($item['type'] === 'attendance')
                            <x-lucide-calendar-check class="h-3.5 w-3.5" />
                        @else
                            <x-lucide-activity class="h-3.5 w-3.5" />
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                            <p class="font-semibold text-slate-950">{{ $item['label'] }}</p>
                            <div class="flex items-center gap-2 sm:justify-end">
                                <p class="text-xs font-medium text-slate-500">{{ $item['occurred_at_display'] ?? 'Undated' }}</p>
                                @if ($canManage)
                                    <div class="flex items-center gap-1">
                                        <button type="button" hx-get="{{ route('people.activities.modal.edit', [$person, $item['id']]) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:border-slate-300 hover:text-slate-950" aria-label="Edit activity" title="Edit activity">
                                            <x-lucide-pencil class="h-3.5 w-3.5" />
                                        </button>
                                        <button type="button" hx-delete="{{ route('activities.destroy', $item['id']) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" hx-confirm="Delete this activity?" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-rose-200 bg-white text-rose-500 transition hover:border-rose-300 hover:text-rose-700" aria-label="Delete activity" title="Delete activity">
                                            <x-lucide-trash-2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                        @if ($item['meta'])
                            <p class="mt-1 text-xs font-medium uppercase tracking-[0.12em] text-slate-400">{{ $item['meta'] }}</p>
                        @endif
                        @if ($item['body'])
                            <x-markdown-render :content="$item['body']" :format="$item['format'] ?? 'markdown'" class="mt-2 text-sm leading-6 text-slate-700" />
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">No recent activity has been recorded.</div>
        @endforelse
    </div>
</section>
