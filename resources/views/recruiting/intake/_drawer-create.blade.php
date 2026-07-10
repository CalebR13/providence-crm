<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-3xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-600">Recruit Intake</p>
                <h3 class="text-xl font-semibold text-slate-950">New Recruit</h3>
                <p class="mt-1 text-sm text-slate-500">Fast card entry with duplicate checks.</p>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>
    </div>

    <form id="recruit-intake-form-drawer" method="POST" action="{{ route('recruiting.intake.store') }}" hx-post="{{ route('recruiting.intake.store') }}" hx-target="#record-drawer" hx-swap="innerHTML" class="flex-1 overflow-y-auto bg-white">
        @include('recruiting.intake._form', ['formId' => 'recruit-intake-form-drawer', 'drawer' => true])
    </form>
</aside>
