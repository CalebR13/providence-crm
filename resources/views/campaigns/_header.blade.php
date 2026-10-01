<div class="flex flex-col items-start justify-between gap-3 sm:flex-row sm:items-center sm:gap-4">
    <div class="min-w-0">
        <h1 class="truncate text-xl font-semibold text-white">{{ $campaign->name }}</h1>
        <p class="mt-1 text-xs text-slate-300">{{ $campaign->purpose ?: 'Outreach call campaign' }}</p>
    </div>
    <div class="flex shrink-0 items-center gap-2">
        <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-white">{{ $campaign->status }}</span>
        @if ($campaign->isActive() && ($canManage ?? false))
            <x-new-record-button
                :href="route('campaign-members.index', ['campaign_id' => $campaign->id])"
                :drawer-href="route('campaigns.members.drawer.create', $campaign)"
                drawer-key="campaigns:{{ $campaign->id }}:members.create"
                label="Add members"
            />
        @endif
    </div>
</div>
