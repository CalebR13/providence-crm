@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full border-l-4 border-sky-400 bg-white/10 py-2 ps-3 pe-4 text-start text-base font-medium text-white focus:border-sky-300 focus:bg-white/15 focus:text-white focus:outline-none transition duration-150 ease-in-out'
            : 'block w-full border-l-4 border-transparent py-2 ps-3 pe-4 text-start text-base font-medium text-slate-300 hover:border-slate-500 hover:bg-white/5 hover:text-white focus:border-slate-500 focus:bg-white/5 focus:text-white focus:outline-none transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
