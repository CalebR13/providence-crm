@php
    $fieldId = 'event-field-'.$field;
    $displayValue = match ($field) {
        'name' => $eventYear->display_name,
        'year' => $eventYear->year,
        'status' => str($eventYear->status)->replace('_', ' ')->title(),
        'starts_at' => optional($eventYear->starts_at)->format('M j, Y g:i A') ?: 'N/A',
        'ends_at' => optional($eventYear->ends_at)->format('M j, Y g:i A') ?: 'N/A',
        'location' => $eventYear->location ?: $eventYear->event->default_location ?: 'N/A',
        default => 'N/A',
    };
@endphp

<div id="{{ $fieldId }}">
    <p class="crm-muted">{{ $label }}</p>
    <button
        type="button"
        hx-get="{{ route('events.fields.edit', [$eventYear, $field]) }}"
        hx-target="#{{ $fieldId }}"
        hx-swap="outerHTML"
        class="group mt-1.5 w-full rounded-xl border border-transparent px-3 py-2 text-left transition hover:border-sky-200 hover:bg-sky-50/70 focus:outline-none focus:ring-2 focus:ring-sky-500"
        title="Click to edit {{ strtolower($label) }}"
    >
        <span class="block text-lg font-semibold text-slate-950">{{ $displayValue }}</span>
        <span class="mt-1 hidden items-center gap-1 text-xs font-semibold text-sky-700 group-hover:inline-flex group-focus:inline-flex">
            <x-lucide-pencil class="h-3.5 w-3.5" />
            <span>Click to edit</span>
        </span>
    </button>
</div>
