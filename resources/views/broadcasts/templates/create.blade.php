<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Broadcasts</h2>
            <p class="mt-2 text-sm text-slate-300">Bulk email to people in Bridge.</p>
        </div>
    </x-slot>

    <div class="crm-shell space-y-4">
        @include('broadcasts._tabs', ['active' => 'templates'])

        <x-flash-message />

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <div class="min-w-0 space-y-6">
                <section class="crm-panel overflow-hidden">
                    <div class="border-b border-slate-200 px-6 py-5">
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Templates</p>
                        <h3 class="mt-2 text-xl font-semibold text-slate-950">New template</h3>
                        <p class="mt-1 max-w-2xl text-sm text-slate-500">Paste or upload a complete HTML email. You can preview it after saving.</p>
                    </div>

                    @include('broadcasts.templates._form', [
                        'template' => $template,
                        'action' => route('broadcasts.templates.store'),
                        'method' => 'POST',
                        'submitLabel' => 'Save template',
                    ])
                </section>

                @include('broadcasts.templates._llm-brief')
            </div>

            <div class="min-w-0">
                @include('broadcasts.templates._merge-tags', ['showContentSlot' => true])
            </div>
        </div>
    </div>
</x-app-layout>
