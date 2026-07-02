@php
    $editing = $editing ?? false;
@endphp

<tr id="tag-row-{{ $tag->id }}" @class(['bg-slate-50/70 text-slate-400' => ! $tag->isActive()])>
    <td class="px-6 py-4">
        @if ($editing)
            <form id="tag-name-{{ $tag->id }}" method="POST" action="{{ route('admin.settings.tags.update', $tag) }}" hx-patch="{{ route('admin.settings.tags.update', $tag) }}" hx-target="#tag-row-{{ $tag->id }}" hx-swap="outerHTML" class="flex min-w-72 items-center gap-2">
                @csrf
                @method('PATCH')
                <input name="name" value="{{ old('name', $tag->name) }}" required autofocus @class([
                    'crm-input-dense font-semibold',
                    'text-slate-950' => $tag->isActive(),
                    'text-slate-500' => ! $tag->isActive(),
                ])>
                <button type="submit" class="inline-flex h-9 items-center rounded-md bg-cyan-700 px-3 text-xs font-semibold uppercase tracking-widest text-white transition hover:bg-cyan-600">Save</button>
                <button type="button" hx-get="{{ route('admin.settings.tags.row', $tag) }}" hx-target="#tag-row-{{ $tag->id }}" hx-swap="outerHTML" class="inline-flex h-9 items-center rounded-md border border-slate-300 px-3 text-xs font-semibold uppercase tracking-widest text-slate-700 transition hover:bg-slate-50">Cancel</button>
            </form>
        @else
            <div class="flex min-w-64 items-center gap-2">
                <p @class(['font-semibold', 'text-slate-950' => $tag->isActive(), 'text-slate-500' => ! $tag->isActive()])>{{ $tag->name }}</p>
                <button type="button" hx-get="{{ route('admin.settings.tags.edit-row', $tag) }}" hx-target="#tag-row-{{ $tag->id }}" hx-swap="outerHTML" class="inline-flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" title="Edit tag name">
                    <x-lucide-pencil class="h-3.5 w-3.5" />
                </button>
            </div>
        @endif
        <p class="mt-1 text-xs text-slate-400">{{ $tag->slug }}</p>
    </td>
    <td @class(['px-6 py-4', 'text-slate-700' => $tag->isActive(), 'text-slate-400' => ! $tag->isActive()])>{{ $tag->type ?: 'General' }}</td>
    <td class="px-6 py-4">
        @if ($tag->isActive())
            <span class="inline-flex rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-emerald-700">Active</span>
        @else
            <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-slate-600">Inactive</span>
        @endif
    </td>
    <td @class(['px-6 py-4', 'text-slate-700' => $tag->isActive(), 'text-slate-400' => ! $tag->isActive()])>{{ number_format($tag->records_count) }} {{ str('record')->plural($tag->records_count) }}</td>
    <td @class(['px-6 py-4', 'text-slate-700' => $tag->isActive(), 'text-slate-400' => ! $tag->isActive()])>{{ $tag->updated_at?->format('M j, Y') }}</td>
    <td class="px-6 py-4">
        <div class="flex flex-wrap justify-end gap-3">
            <form method="POST" action="{{ route('admin.settings.tags.status.update', $tag) }}" hx-patch="{{ route('admin.settings.tags.status.update', $tag) }}" hx-target="#tag-row-{{ $tag->id }}" hx-swap="outerHTML">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ $tag->isActive() ? 'inactive' : 'active' }}">
                <button type="submit" class="inline-flex items-center rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-slate-700 transition hover:bg-slate-50">
                    {{ $tag->isActive() ? 'Inactivate' : 'Activate' }}
                </button>
            </form>

            @if ((int) $tag->records_count === 0)
                <form method="POST" action="{{ route('admin.settings.tags.destroy', $tag) }}" onsubmit="return confirm('Delete this tag? This cannot be undone.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex items-center rounded-md border border-red-200 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-red-700 transition hover:bg-red-50">Delete</button>
                </form>
            @else
                <span class="inline-flex items-center rounded-md border border-slate-200 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-slate-400" title="Only unused tags can be deleted.">Delete</span>
            @endif
        </div>
    </td>
</tr>
