<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">New Church</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            @if ($integrationSource === 'maverick')
                <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    <p class="font-semibold">Add this church to the Bridge directory</p>
                    <p class="mt-1">Confirm the church does not already exist before creating it. Exact name, city, and state matches will be blocked.</p>
                </div>
            @endif

            <form method="POST" action="{{ route('churches.store') }}">
                @if ($integrationSource === 'maverick')
                    <input type="hidden" name="source" value="maverick">
                    <input type="hidden" name="state" value="{{ $integrationState }}">
                @endif
                @include('churches._form', [
                    'submitLabel' => 'Create church',
                    'cancelRoute' => route('churches.index'),
                ])
            </form>
        </div>
    </div>
</x-app-layout>
