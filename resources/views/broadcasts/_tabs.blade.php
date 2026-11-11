{{-- Usage: @include('broadcasts._tabs', ['active' => 'broadcasts' | 'templates']) --}}
@php
    $active = $active ?? 'broadcasts';
    $tabClass = fn (string $key): string => 'inline-flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold transition '
        .($active === $key ? 'bg-sky-50 text-sky-800 ring-1 ring-sky-100' : 'text-slate-600 hover:bg-white hover:text-slate-950');
@endphp
<nav class="flex flex-wrap items-center gap-2" aria-label="Broadcast sections">
    <a href="{{ route('broadcasts.index') }}" class="{{ $tabClass('broadcasts') }}" @if ($active === 'broadcasts') aria-current="page" @endif>
        <x-lucide-send class="h-4 w-4" />
        <span>Broadcasts</span>
    </a>
    <a href="{{ route('broadcasts.templates.index') }}" class="{{ $tabClass('templates') }}" @if ($active === 'templates') aria-current="page" @endif>
        <x-lucide-layout-template class="h-4 w-4" />
        <span>Templates</span>
    </a>
</nav>
