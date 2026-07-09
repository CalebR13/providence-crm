<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>

<aside class="crm-drawer max-w-2xl">
    <div class="flex h-full flex-col">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Attendance</p>
                <h3 class="text-lg font-semibold text-slate-950">{{ $selectedAttendanceChurch ? 'Manage Church Attendance' : 'Add Church' }}</h3>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <div class="flex-1 overflow-y-auto p-5">
            <p class="text-sm text-slate-600">Choose a church, then manage who attended.</p>

            <div class="mt-5">
                <x-church-search-select
                    name="attendance_church_id"
                    label="Church"
                    :selected="$selectedAttendanceChurch?->id"
                    empty-option="Select a church"
                    :on-selected-hx-get="route('events.attendances.drawer.church.group', $eventYear)"
                    on-selected-hx-target="#attendance-church-drawer-group"
                />
            </div>

            <div id="attendance-church-drawer-group" class="mt-6">
                @include('events._attendance-drawer-church-group')
            </div>
        </div>
    </div>
</aside>
