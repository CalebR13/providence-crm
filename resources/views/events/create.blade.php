<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">New Event</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <form method="POST" action="{{ route('events.store') }}">
                @include('events._form', [
                    'eventYear' => $eventYear,
                    'submitLabel' => 'Create event',
                    'cancelRoute' => route('events.index'),
                ])
            </form>
        </div>
    </div>
</x-app-layout>
