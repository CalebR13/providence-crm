<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">Log recruiting activity</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <form method="POST" action="{{ route('recruiting-activities.store') }}">
                @include('recruiting-activities._form', [
                    'submitLabel' => 'Create activity',
                    'cancelRoute' => route('recruiting-activities.index'),
                ])
            </form>
        </div>
    </div>
</x-app-layout>
