<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="document.getElementById('record-drawer').replaceChildren()"></div>

<aside class="crm-drawer max-w-xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Activity Settings</p>
                <h3 class="text-xl font-semibold text-slate-950">Add Activity Type</h3>
                <p class="mt-1 text-sm text-slate-500">Create a selectable type for activity records.</p>
            </div>
            <button type="button" class="crm-toolbar-button" onclick="document.getElementById('record-drawer').replaceChildren()">Esc</button>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.activity-types.store') }}" hx-post="{{ route('admin.settings.activity-types.store') }}" hx-target="#activity-type-settings-rows" hx-swap="beforeend" class="space-y-6 p-5">
        @csrf

        @include('admin.settings.activity-types._form', ['activityType' => $activityType, 'statuses' => $statuses, 'categories' => $categories, 'includeSlug' => true])

        <div class="flex flex-wrap justify-end gap-3">
            <button type="button" class="crm-button-secondary" onclick="document.getElementById('record-drawer').replaceChildren()">Cancel</button>
            <button type="submit" class="crm-button-primary">Add Activity Type</button>
        </div>
    </form>
</aside>
