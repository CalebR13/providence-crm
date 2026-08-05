<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-cyan-300">Outreach</p>
                <h1 class="mt-1 text-3xl font-semibold text-white">Campaigns</h1>
                <p class="mt-2 text-sm text-slate-300">Independent calling efforts with their own stages, assignments, and history.</p>
            </div>
            @if (auth()->user()->isSystemAdmin())<button type="button" hx-get="{{ route('campaigns.drawer.create') }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary"><x-lucide-plus class="h-4 w-4" /> New campaign</button>@endif
        </div>
    </x-slot>

    <div class="crm-shell space-y-5 py-5">
        <x-flash-message />

        <div class="grid gap-4 xl:grid-cols-2">
            @forelse ($campaigns as $campaign)
                <article class="crm-panel overflow-hidden transition-[border-color,box-shadow] duration-150 hover:border-cyan-300 hover:shadow-lg">
                    <a href="{{ route('campaign-members.index', ['campaign_id' => $campaign->id]) }}" class="group block focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-cyan-400">
                        <div class="border-b border-slate-200 bg-gradient-to-br from-slate-950 via-slate-900 to-cyan-950 p-5 text-white">
                            <div class="flex items-start justify-between gap-4">
                                <div><p class="text-xs font-bold uppercase tracking-[0.16em] text-cyan-300">{{ str($campaign->type)->headline() }}</p><h2 class="mt-1 text-xl font-semibold">{{ $campaign->name }}</h2><p class="mt-2 text-sm text-slate-300">{{ $campaign->purpose ?: 'Campaign calling workspace' }}</p></div>
                                <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide">{{ $campaign->status }}</span>
                            </div>
                            <div class="mt-5 grid grid-cols-2 gap-x-4 gap-y-3 text-sm sm:grid-cols-4">
                                <div><p class="text-2xl font-semibold">{{ number_format($campaign->active_members_count) }}</p><p class="text-slate-400">Members</p></div>
                                <div><p class="text-2xl font-semibold">{{ number_format($campaign->needs_call_count) }}</p><p class="text-slate-400">Needs call</p></div>
                                <div><p class="text-2xl font-semibold">{{ number_format($campaign->follow_up_due_count) }}</p><p class="text-slate-400">Follow-up due</p></div>
                                <div><p class="text-2xl font-semibold">{{ number_format($campaign->unassigned_count) }}</p><p class="text-slate-400">Unassigned</p></div>
                            </div>
                        </div>
                    </a>
                    <div class="flex flex-col gap-3 border-t border-slate-200 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm text-slate-700">
                            <span class="mr-2 font-semibold text-slate-500">Stages</span>
                            <ol class="inline-flex flex-wrap items-center gap-x-2 gap-y-1" aria-label="Campaign stages">
                                @foreach ($campaign->stages as $stage)
                                    <li class="inline-flex items-center gap-x-2">
                                        <span>{{ $stage->name }}</span>
                                        @unless ($loop->last)<span class="text-slate-300" aria-hidden="true">&rarr;</span>@endunless
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                        @if (auth()->user()->isSystemAdmin())
                            <a href="{{ route('campaigns.settings', $campaign) }}" class="crm-button-secondary shrink-0"><x-lucide-settings class="h-4 w-4" /> Settings</a>
                        @endif
                    </div>
                </article>
            @empty
                <div class="crm-panel p-10 text-center text-slate-500 xl:col-span-2"><x-lucide-megaphone class="mx-auto h-9 w-9 text-slate-400" /><p class="mt-3 font-semibold">No campaigns yet.</p></div>
            @endforelse
        </div>
    </div>
</x-app-layout>
