@php
    $tag = isset($href) ? 'a' : 'div';
    $classes = 'crm-print-exclude crm-panel-dense px-3 py-1.5 xl:col-span-1';

    if (isset($href)) {
        $classes .= ' transition hover:border-sky-300 hover:bg-sky-50';
    }
@endphp

<{{ $tag }} @if (isset($href)) href="{{ $href }}" @endif class="{{ $classes }}">
    <p class="truncate text-xs font-semibold uppercase text-slate-500">{{ $label }}</p>
    <p class="text-xl font-semibold text-slate-950">{{ $value }}</p>
</{{ $tag }}>
