<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="document.getElementById('record-drawer').replaceChildren()"></div>

<aside class="crm-drawer max-w-xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Activity Settings</p>
                <h3 class="text-xl font-semibold text-slate-950">Edit Activity Type</h3>
                <p class="mt-1 text-sm text-slate-500">Update how this activity type is presented and categorized.</p>
            </div>
            <button type="button" class="crm-toolbar-button" onclick="document.getElementById('record-drawer').replaceChildren()">Esc</button>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.activity-types.update', $activityType) }}" hx-patch="{{ route('admin.settings.activity-types.update', $activityType) }}" hx-target="#activity-type-row-{{ $activityType->id }}" hx-swap="outerHTML" class="space-y-6 p-5">
        @csrf
        @method('PATCH')

        @include('admin.settings.activity-types._form', ['activityType' => $activityType, 'statuses' => $statuses, 'categories' => $categories, 'includeSlug' => false])

        <section class="rounded-2xl border border-slate-200 p-4 text-sm">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Reference</p>
            <dl class="mt-4 grid gap-3 text-slate-700 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">Slug</dt>
                    <dd class="mt-1 font-medium text-slate-950">{{ $activityType->slug }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">Records</dt>
                    <dd class="mt-1 font-medium text-slate-950">{{ number_format($activityType->records_count) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">Updated</dt>
                    <dd class="mt-1 font-medium text-slate-950">{{ $activityType->updated_at?->format('M j, Y') }}</dd>
                </div>
            </dl>
        </section>

        <div class="flex flex-wrap justify-end gap-3">
            <button type="button" class="crm-button-secondary" onclick="document.getElementById('record-drawer').replaceChildren()">Cancel</button>
            <button type="submit" class="crm-button-primary">Save Activity Type</button>
        </div>
    </form>
</aside>
