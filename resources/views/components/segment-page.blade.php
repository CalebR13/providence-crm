@props([
    'segmentName',
    'segmentDescription',
    'tableShell' => false,
])

<x-app-layout>
    <x-slot name="header">
        @include('segments._header', [
            'segmentName' => $segmentName,
            'segmentDescription' => $segmentDescription,
        ])
    </x-slot>

    <div @class(['crm-shell space-y-2', 'crm-table-shell' => $tableShell])>
        @include('segments._tabs')

        {{ $slot }}
    </div>
</x-app-layout>
