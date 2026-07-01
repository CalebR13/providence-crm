@props(['direction'])

@php
    $isAscending = $direction === 'asc';
@endphp

<span {{ $attributes->class('inline-flex items-center') }}>
    @if ($isAscending)
        <x-lucide-arrow-up class="h-3 w-3" aria-hidden="true" />
    @else
        <x-lucide-arrow-down class="h-3 w-3" aria-hidden="true" />
    @endif
    <span class="sr-only">{{ $isAscending ? 'Sorted ascending' : 'Sorted descending' }}</span>
</span>
