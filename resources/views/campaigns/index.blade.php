<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-cyan-300">Outreach</p>
                <h1 class="mt-1 text-3xl font-semibold text-white">Campaigns</h1>
                <p class="mt-2 text-sm text-slate-300">Independent calling efforts with their own stages, assignments, and history.</p>
            </div>
        </div>
    </x-slot>

    <div class="crm-shell space-y-5 py-5">
        <x-flash-message />

        @if (auth()->user()->isSystemAdmin())
            <section class="crm-panel p-5" x-data="{ open: false }">
                <div class="flex items-center justify-between gap-3">
                    <div><h2 class="font-semibold text-slate-950">Create campaign</h2><p class="text-sm text-slate-500">New campaigns receive a reusable default calling pipeline.</p></div>
                    <button type="button" class="crm-button-primary" @click="open = !open"><x-lucide-plus class="h-4 w-4" /> New campaign</button>
                </div>
                <form x-show="open" x-transition method="POST" action="{{ route('campaigns.store') }}" class="mt-5 grid gap-4 border-t border-slate-200 pt-5 md:grid-cols-3" style="display: none;">
                    @csrf
                    <label class="block md:col-span-2"><span class="text-sm font-semibold text-slate-700">Name</span><input name="name" class="crm-input mt-1" required placeholder="Old Paths 2026"></label>
                    <label class="block"><span class="text-sm font-semibold text-slate-700">Type</span><input name="type" value="outreach" class="crm-input mt-1" required></label>
                    <label class="block"><span class="text-sm font-semibold text-slate-700">Linked event year</span><select name="event_year_id" class="crm-select mt-1"><option value="">None</option>@foreach ($eventYears as $eventYear)<option value="{{ $eventYear->id }}">{{ $eventYear->display_name }}</option>@endforeach</select></label>
                    <label class="block"><span class="text-sm font-semibold text-slate-700">Starts</span><input type="date" name="starts_on" class="crm-input mt-1"></label>
                    <label class="block"><span class="text-sm font-semibold text-slate-700">Ends</span><input type="date" name="ends_on" class="crm-input mt-1"></label>
                    <label class="block"><span class="text-sm font-semibold text-slate-700">Status</span><select name="status" class="crm-select mt-1">@foreach (App\Models\Campaign::STATUSES as $status)<option value="{{ $status }}" @selected($status === 'active')>{{ str($status)->title() }}</option>@endforeach</select></label>
                    <label class="block md:col-span-2"><span class="text-sm font-semibold text-slate-700">Purpose</span><textarea name="purpose" class="crm-input mt-1" rows="2"></textarea></label>
                    <div class="flex items-end justify-end"><button class="crm-button-primary" type="submit">Create campaign</button></div>
                </form>
            </section>
        @endif

        <div class="grid gap-4 xl:grid-cols-2">
            @forelse ($campaigns as $campaign)
                <article class="crm-panel overflow-hidden">
                    <a href="{{ route('campaign-members.index', ['campaign_id' => $campaign->id]) }}" class="block border-b border-slate-200 bg-gradient-to-br from-slate-950 via-slate-900 to-cyan-950 p-5 text-white transition hover:from-slate-900">
                        <div class="flex items-start justify-between gap-4">
                            <div><p class="text-xs font-bold uppercase tracking-[0.16em] text-cyan-300">{{ str($campaign->type)->headline() }}</p><h2 class="mt-1 text-xl font-semibold">{{ $campaign->name }}</h2><p class="mt-2 text-sm text-slate-300">{{ $campaign->purpose ?: 'Campaign calling workspace' }}</p></div>
                            <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide">{{ $campaign->status }}</span>
                        </div>
                        <div class="mt-5 grid grid-cols-3 gap-3 text-sm"><div><p class="text-2xl font-semibold">{{ number_format($campaign->active_members_count) }}</p><p class="text-slate-400">Members</p></div><div><p class="text-2xl font-semibold">{{ number_format($campaign->callable_members_count) }}</p><p class="text-slate-400">Callable</p></div><div><p class="text-sm font-semibold">{{ $campaign->eventYear?->display_name ?: 'Independent' }}</p><p class="text-slate-400">Event link</p></div></div>
                    </a>
                    <div class="p-5">
                        <div class="flex flex-wrap gap-2">@foreach ($campaign->stages as $stage)<span class="crm-chip">{{ $stage->name }}</span>@endforeach</div>
                        @if (auth()->user()->isSystemAdmin())
                            <details class="mt-4 border-t border-slate-200 pt-4">
                                <summary class="cursor-pointer text-sm font-semibold text-slate-700">Configure stages</summary>
                                <div class="mt-3 space-y-2">
                                    @foreach ($campaign->stages as $stage)
                                        <form method="POST" action="{{ route('campaigns.stages.update', [$campaign, $stage]) }}" class="grid gap-2 rounded-xl bg-slate-50 p-3 sm:grid-cols-[1fr_5rem_1fr_auto_auto]">
                                            @csrf @method('PATCH')
                                            <input name="name" value="{{ $stage->name }}" class="crm-input-dense" required>
                                            <input name="position" type="number" min="1" value="{{ $stage->position }}" class="crm-input-dense" required>
                                            <input name="reporting_category" value="{{ $stage->reporting_category }}" class="crm-input-dense" placeholder="Reporting category">
                                            <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="is_terminal" value="1" @checked($stage->is_terminal)> Terminal</label>
                                            <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="is_active" value="1" @checked($stage->is_active)> Active</label>
                                            <button class="crm-button-secondary sm:col-span-5" type="submit">Save {{ $stage->name }}</button>
                                        </form>
                                    @endforeach
                                    <form method="POST" action="{{ route('campaigns.stages.store', $campaign) }}" class="grid gap-2 rounded-xl border border-dashed border-slate-300 p-3 sm:grid-cols-3">
                                        @csrf
                                        <input name="name" class="crm-input-dense" placeholder="New stage name" required>
                                        <input name="reporting_category" class="crm-input-dense" placeholder="Reporting category">
                                        <button class="crm-button-secondary" type="submit"><x-lucide-plus class="h-4 w-4" /> Add stage</button>
                                    </form>
                                </div>
                            </details>
                        @endif
                    </div>
                </article>
            @empty
                <div class="crm-panel p-10 text-center text-slate-500 xl:col-span-2"><x-lucide-megaphone class="mx-auto h-9 w-9 text-slate-400" /><p class="mt-3 font-semibold">No campaigns yet.</p></div>
            @endforelse
        </div>
    </div>
</x-app-layout>
