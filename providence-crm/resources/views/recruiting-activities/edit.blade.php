<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">Edit recruiting activity</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <form method="POST" action="{{ route('recruiting-activities.update', $activity) }}">
                @method('PUT')
                @include('recruiting-activities._form', [
                    'submitLabel' => 'Save changes',
                    'cancelRoute' => route('recruiting-activities.show', $activity),
                ])
            </form>
        </div>
    </div>
</x-app-layout>
