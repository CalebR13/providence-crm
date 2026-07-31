@php
    $user = auth()->user();
    $segments = collect([
        ['name' => 'Recruiting', 'scope' => 'recruiting', 'route' => 'recruiting.index', 'active' => request()->routeIs('recruiting.*')],
        ['name' => 'Academic', 'scope' => 'academic', 'route' => 'segments.academic.index', 'active' => request()->routeIs('segments.academic.*')],
        ['name' => 'Ministry', 'scope' => 'ministry', 'route' => 'segments.ministry.index', 'active' => request()->routeIs('segments.ministry.*')],
        ['name' => 'Guest Speakers', 'scope' => 'guest_speakers', 'route' => 'segments.guest-speakers.index', 'active' => request()->routeIs('segments.guest-speakers.*')],
    ])->filter(fn (array $segment) => $user?->canAccessSegment($segment['scope']));
@endphp

<div class="crm-print-exclude flex gap-1.5 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1 shadow-sm shadow-slate-950/5">
    @foreach ($segments as $segment)
        <a
            href="{{ route($segment['route']) }}"
            @class([
                'shrink-0 rounded-lg px-2.5 py-1.5 text-sm font-semibold transition',
                'bg-slate-950 text-white shadow-sm' => $segment['active'],
                'text-slate-600 hover:bg-slate-100 hover:text-slate-950' => ! $segment['active'],
            ])
        >{{ $segment['name'] }}</a>
    @endforeach
</div>
