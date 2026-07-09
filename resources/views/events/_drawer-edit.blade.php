<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Event Details</p>
                <h3 class="text-xl font-semibold text-slate-950">Edit event occurrence</h3>
                <p class="mt-1 text-sm text-slate-500">Update the year, dates, location, and display details.</p>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>
    </div>

    <div class="p-5">
        <form method="POST" action="{{ route('events.update', $eventYear) }}" hx-patch="{{ route('events.update', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML">
            @method('PATCH')
            @include('events._form', [
                'eventYear' => $eventYear,
                'submitLabel' => 'Save event',
                'cancelRoute' => route('events.show', $eventYear),
                'cancelDrawerClose' => true,
            ])
        </form>
    </div>
</aside>
