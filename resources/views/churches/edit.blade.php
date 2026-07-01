<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">Edit church</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <form method="POST" action="{{ route('churches.update', $church) }}">
                @method('PUT')
                @include('churches._form', [
                    'submitLabel' => 'Save changes',
                    'cancelRoute' => route('churches.show', $church),
                ])
            </form>
        </div>
    </div>
</x-app-layout>
