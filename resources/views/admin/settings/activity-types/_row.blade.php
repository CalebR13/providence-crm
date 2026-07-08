<tr id="activity-type-row-{{ $activityType->id }}" @class(['bg-slate-50/70 text-slate-400' => ! $activityType->isActive()])>
    <td class="px-6 py-4">
        <div class="flex min-w-64 items-center gap-2">
            <p @class(['font-semibold', 'text-slate-950' => $activityType->isActive(), 'text-slate-500' => ! $activityType->isActive()])>{{ $activityType->name }}</p>
            <button type="button" hx-get="{{ route('admin.settings.activity-types.drawer.edit', $activityType) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="inline-flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" title="Edit activity type">
                <x-lucide-pencil class="h-3.5 w-3.5" />
            </button>
        </div>
        <p class="mt-1 text-xs text-slate-400">{{ $activityType->slug }}</p>
    </td>
    <td class="px-6 py-4">
        @if (filled($activityType->description))
            <p @class(['max-w-md whitespace-normal leading-5', 'text-slate-700' => $activityType->isActive(), 'text-slate-400' => ! $activityType->isActive()])>{{ $activityType->description }}</p>
        @else
            <span class="text-sm text-slate-400">No description</span>
        @endif
    </td>
    <td @class(['px-6 py-4', 'text-slate-700' => $activityType->isActive(), 'text-slate-400' => ! $activityType->isActive()])>{{ str($activityType->category)->headline() }}</td>
    <td class="px-6 py-4">
        @if ($activityType->isActive())
            <span class="inline-flex rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-emerald-700">Active</span>
        @else
            <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-slate-600">Inactive</span>
        @endif
    </td>
    <td @class(['px-6 py-4', 'text-slate-700' => $activityType->isActive(), 'text-slate-400' => ! $activityType->isActive()])>{{ number_format($activityType->records_count) }} {{ str('record')->plural($activityType->records_count) }}</td>
    <td @class(['px-6 py-4', 'text-slate-700' => $activityType->isActive(), 'text-slate-400' => ! $activityType->isActive()])>{{ $activityType->updated_at?->format('M j, Y') }}</td>
    <td class="px-6 py-4">
        <div class="flex flex-wrap justify-end gap-3">
            <form method="POST" action="{{ route('admin.settings.activity-types.status.update', $activityType) }}" hx-patch="{{ route('admin.settings.activity-types.status.update', $activityType) }}" hx-target="#activity-type-row-{{ $activityType->id }}" hx-swap="outerHTML">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ $activityType->isActive() ? 'inactive' : 'active' }}">
                <button type="submit" class="inline-flex items-center rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-slate-700 transition hover:bg-slate-50">
                    {{ $activityType->isActive() ? 'Inactivate' : 'Activate' }}
                </button>
            </form>

            @if ((int) $activityType->records_count === 0)
                <form method="POST" action="{{ route('admin.settings.activity-types.destroy', $activityType) }}" onsubmit="return confirm('Delete this activity type? This cannot be undone.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex items-center rounded-md border border-red-200 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-red-700 transition hover:bg-red-50">Delete</button>
                </form>
            @else
                <span class="inline-flex items-center rounded-md border border-slate-200 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-slate-400" title="Only unused activity types can be deleted.">Delete</span>
            @endif
        </div>
    </td>
</tr>
