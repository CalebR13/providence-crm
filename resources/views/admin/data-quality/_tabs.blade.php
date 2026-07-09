<div class="flex gap-1.5 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1 shadow-sm shadow-slate-950/5">
    @foreach ($tabs as $tab)
        <a
            href="{{ $tab['route'] }}"
            @class([
                'shrink-0 rounded-lg px-2.5 py-1.5 text-sm font-semibold transition',
                'bg-slate-950 text-white shadow-sm' => $tab['active'],
                'text-slate-600 hover:bg-slate-100 hover:text-slate-950' => ! $tab['active'],
            ])
        >
            <span>{{ $tab['name'] }}</span>
            <span @class([
                'ml-1 rounded-full px-1.5 py-0.5 text-[0.68rem]',
                'bg-white/15 text-white' => $tab['active'],
                'bg-slate-100 text-slate-500' => ! $tab['active'],
            ])>{{ number_format($tab['count']) }}</span>
        </a>
    @endforeach
</div>
