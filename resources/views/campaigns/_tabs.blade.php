<nav class="crm-print-exclude flex flex-wrap items-center gap-2" aria-label="Campaign navigation">
    @foreach ([
        'overview' => ['label' => 'Overview', 'url' => route('campaigns.show', $campaign)],
        'members' => ['label' => 'Members', 'url' => route('campaign-members.index', ['campaign_id' => $campaign->id])],
    ] as $key => $tab)
        <a href="{{ $tab['url'] }}" @class(['crm-chip border transition', 'border-sky-300 bg-sky-50 text-sky-800' => $active === $key, 'border-slate-200 bg-white text-slate-600 hover:border-sky-200' => $active !== $key])>{{ $tab['label'] }}</a>
    @endforeach
    @if (auth()->user()->isSystemAdmin())
        <a href="{{ route('campaigns.settings', $campaign) }}" @class(['crm-chip border transition', 'border-sky-300 bg-sky-50 text-sky-800' => $active === 'settings', 'border-slate-200 bg-white text-slate-600 hover:border-sky-200' => $active !== 'settings'])>Settings</a>
    @endif
</nav>
