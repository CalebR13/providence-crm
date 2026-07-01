<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">Edit person</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <form method="POST" action="{{ route('people.update', $person) }}">
                @method('PUT')
                @include('people._form', [
                    'submitLabel' => 'Save changes',
                    'cancelRoute' => route('people.show', $person),
                ])
            </form>
        </div>
    </div>
</x-app-layout>
