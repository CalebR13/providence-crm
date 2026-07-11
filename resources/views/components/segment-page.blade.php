@props([
    'segmentName',
    'segmentDescription',
    'tableShell' => false,
    'createHref' => null,
    'createLabel' => null,
    'createType' => 'person',
    'createDrawerHref' => null,
    'createDrawerKey' => null,
])

<x-app-layout>
    <x-slot name="header">
        @include('segments._header', [
            'segmentName' => $segmentName,
            'segmentDescription' => $segmentDescription,
            'createHref' => $createHref,
            'createLabel' => $createLabel,
            'createType' => $createType,
            'createDrawerHref' => $createDrawerHref,
            'createDrawerKey' => $createDrawerKey,
        ])
    </x-slot>

    <div @class(['crm-shell space-y-2', 'crm-table-shell' => $tableShell])>
        @include('segments._tabs')

        {{ $slot }}
    </div>
</x-app-layout>
