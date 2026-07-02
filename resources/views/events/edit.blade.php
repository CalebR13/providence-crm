<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">Edit Event</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <form method="POST" action="{{ route('events.update', $event) }}">
                @method('PUT')
                @include('events._form', [
                    'submitLabel' => 'Save event',
                    'cancelRoute' => route('events.show', $event),
                ])
            </form>
        </div>
    </div>
</x-app-layout>
