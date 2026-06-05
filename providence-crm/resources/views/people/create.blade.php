<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">Add person</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <form method="POST" action="{{ route('people.store') }}">
                @include('people._form', [
                    'submitLabel' => 'Create person',
                    'cancelRoute' => route('people.index'),
                ])
            </form>
        </div>
    </div>
</x-app-layout>
