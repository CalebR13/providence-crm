<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-semibold uppercase tracking-[0.26em] text-cyan-100/70">Recruit Intake</p>
                <h2 class="mt-1 text-3xl font-semibold text-white">New Recruit</h2>
                <p class="mt-2 max-w-2xl text-sm text-slate-300">Mobile-ready card entry for tour and recruiting follow-up.</p>
            </div>
            <a href="{{ route('recruiting.index') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Recruiting Pipeline</a>
        </div>
    </x-slot>

    <div class="crm-shell max-w-4xl space-y-4">
        <x-flash-message />

        <div class="crm-panel overflow-hidden">
            <form id="recruit-intake-form" method="POST" action="{{ route('recruiting.intake.store') }}" class="bg-white">
                @include('recruiting.intake._form', ['formId' => 'recruit-intake-form', 'drawer' => false])
            </form>
        </div>
    </div>
</x-app-layout>
