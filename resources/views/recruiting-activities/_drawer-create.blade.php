<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">New Activity</p>
                <h3 class="text-xl font-semibold text-slate-950">Log recruiting activity</h3>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>
    </div>

    <div class="p-5">
        <form method="POST" action="{{ route('activities.store') }}" hx-post="{{ route('activities.store') }}" hx-target="#record-drawer" hx-swap="innerHTML">
            @include('recruiting-activities._form', [
                'submitLabel' => 'Create activity',
                'cancelRoute' => route('activities.index'),
                'cancelDrawerClose' => true,
            ])
        </form>
    </div>
</aside>
