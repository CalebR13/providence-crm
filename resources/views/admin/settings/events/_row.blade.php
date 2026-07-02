<tr id="event-row-{{ $event->id }}">
    @if ($editing ?? false)
        <td colspan="8" class="px-6 py-4">
            <form method="POST" action="{{ route('admin.settings.events.update', $event) }}" hx-patch="{{ route('admin.settings.events.update', $event) }}" hx-target="#event-row-{{ $event->id }}" hx-swap="outerHTML" class="grid gap-3 lg:grid-cols-[minmax(12rem,1fr)_12rem_12rem_minmax(12rem,1fr)_auto_auto]">
                @csrf
                @method('PATCH')
                <input name="name" value="{{ old('name', $event->name) }}" class="crm-input-dense" required>
                <select name="type" class="crm-select-dense" required>
                    @foreach ($types as $type)
                        <option value="{{ $type }}" @selected(old('type', $event->type) === $type)>{{ str($type)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
                <select name="target_audience" class="crm-select-dense">
                    <option value="">Audience</option>
                    @foreach ($targetAudiences as $audience)
                        <option value="{{ $audience }}" @selected(old('target_audience', $event->target_audience) === $audience)>{{ str($audience)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
                <input name="default_location" value="{{ old('default_location', $event->default_location) }}" class="crm-input-dense" placeholder="Default location">
                <input type="hidden" name="active" value="{{ $event->active ? 1 : 0 }}">
                <input type="hidden" name="source" value="{{ $event->source ?: 'manual' }}">
                <button type="submit" class="crm-button-primary justify-center">Save</button>
                <button type="button" hx-get="{{ route('admin.settings.events.row', $event) }}" hx-target="#event-row-{{ $event->id }}" hx-swap="outerHTML" class="crm-button-secondary justify-center">Cancel</button>
            </form>
        </td>
    @else
        <td class="px-6 py-4">
            <p class="font-semibold text-slate-950">{{ $event->name }}</p>
            @if ($event->default_location)
                <p class="mt-1 text-xs text-slate-500">{{ $event->default_location }}</p>
            @endif
        </td>
        <td class="px-6 py-4 text-slate-600">{{ str($event->type)->replace('_', ' ')->title() }}</td>
        <td class="px-6 py-4 text-slate-600">{{ $event->target_audience ? str($event->target_audience)->replace('_', ' ')->title() : 'N/A' }}</td>
        <td class="px-6 py-4">
            <form method="POST" action="{{ route('admin.settings.events.status.update', $event) }}" hx-patch="{{ route('admin.settings.events.status.update', $event) }}" hx-target="#event-row-{{ $event->id }}" hx-swap="outerHTML">
                @csrf
                @method('PATCH')
                <input type="hidden" name="active" value="{{ $event->active ? 0 : 1 }}">
                <button type="submit" @class([
                    'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold',
                    'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100' => $event->active,
                    'bg-slate-100 text-slate-600 ring-1 ring-slate-200' => ! $event->active,
                ])>{{ $event->active ? 'Active' : 'Inactive' }}</button>
            </form>
        </td>
        <td class="px-6 py-4 text-slate-600">{{ $event->years_count }}</td>
        <td class="px-6 py-4 text-slate-600">{{ $event->year_attendances_count }}</td>
        <td class="px-6 py-4 text-slate-600">{{ $event->updated_at?->format('M j, Y') }}</td>
        <td class="px-6 py-4 text-right">
            <div class="inline-flex items-center justify-end gap-2">
                <button type="button" hx-get="{{ route('admin.settings.events.edit-row', $event) }}" hx-target="#event-row-{{ $event->id }}" hx-swap="outerHTML" class="inline-flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" title="Edit event">
                    <x-lucide-pencil class="h-4 w-4" />
                </button>
                <form method="POST" action="{{ route('admin.settings.events.destroy', $event) }}" onsubmit="return confirm('Delete this event? This cannot be undone.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-red-50 hover:text-red-700" title="Delete event">
                        <x-lucide-trash-2 class="h-4 w-4" />
                    </button>
                </form>
            </div>
        </td>
    @endif
</tr>
