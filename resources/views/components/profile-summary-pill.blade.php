@props([
    'summary',
])

<span @class([
    'inline-flex max-w-full items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1',
    'bg-cyan-50 text-cyan-800 ring-cyan-200' => $summary['tone'] === 'recruiting',
    'bg-emerald-50 text-emerald-800 ring-emerald-200' => $summary['tone'] === 'ministry',
    'bg-violet-50 text-violet-800 ring-violet-200' => $summary['tone'] === 'academic',
    'bg-amber-50 text-amber-800 ring-amber-200' => $summary['tone'] === 'speaker',
    'bg-slate-100 text-slate-700 ring-slate-200' => ! in_array($summary['tone'], ['recruiting', 'ministry', 'academic', 'speaker'], true),
]) title="{{ $summary['detail'] ? $summary['label'].': '.$summary['detail'] : $summary['label'] }}">
    <span>{{ $summary['label'] }}</span>
    @if ($summary['detail'])
        <span class="font-medium opacity-80">{{ $summary['detail'] }}</span>
    @endif
</span>
