<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-sm uppercase tracking-[0.3em] text-sky-200/80">Segments</p>
                <h2 class="mt-2 text-3xl font-semibold text-white">{{ $segmentName }}</h2>
                <p class="mt-2 max-w-2xl text-sm text-slate-300">{{ $segmentDescription }}</p>
            </div>
            <a href="{{ route('people.create') }}" class="crm-button-primary">Add person</a>
        </div>
    </x-slot>

    <div class="crm-shell space-y-4">
        @include('segments._tabs')

        <section class="crm-panel p-6 sm:p-8">
            <div class="max-w-2xl">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Coming next</p>
                <h3 class="mt-2 text-2xl font-semibold text-slate-950">{{ $segmentName }} segment workspace</h3>
                <p class="mt-3 text-sm leading-6 text-slate-600">This segment is reserved for the optimized table, filters, saved views, and metrics for people with the {{ $segmentName }} profile enabled.</p>
            </div>
        </section>
    </div>
</x-app-layout>
