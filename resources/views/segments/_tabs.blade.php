@php
    $segments = [
        ['name' => 'Recruiting', 'route' => 'recruiting.index', 'active' => request()->routeIs('recruiting.*')],
        ['name' => 'Academic', 'route' => 'segments.academic.index', 'active' => request()->routeIs('segments.academic.*')],
        ['name' => 'Ministry', 'route' => 'segments.ministry.index', 'active' => request()->routeIs('segments.ministry.*')],
        ['name' => 'Guest Speakers', 'route' => 'segments.guest-speakers.index', 'active' => request()->routeIs('segments.guest-speakers.*')],
    ];
@endphp

<div class="flex gap-1.5 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1 shadow-sm shadow-slate-950/5">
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
