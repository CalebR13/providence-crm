<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">Add church</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <form method="POST" action="{{ route('churches.store') }}">
                @include('churches._form', [
                    'submitLabel' => 'Create church',
                    'cancelRoute' => route('churches.index'),
                ])
            </form>
        </div>
    </div>
</x-app-layout>
