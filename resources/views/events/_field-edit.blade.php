@php
    $fieldId = 'event-field-'.$field;
    $inputId = $fieldId.'-input';
    $inputValue = old($field, match ($field) {
        'starts_at' => optional($eventYear->starts_at)->format('Y-m-d\TH:i'),
        'ends_at' => optional($eventYear->ends_at)->format('Y-m-d\TH:i'),
        default => $eventYear->{$field},
    });
@endphp

<div id="{{ $fieldId }}">
    <form
        method="POST"
        action="{{ route('events.update', $eventYear) }}"
        hx-patch="{{ route('events.update', $eventYear) }}"
        hx-target="#{{ $fieldId }}"
        hx-swap="outerHTML"
        hx-trigger="change from:input, change from:select, input changed delay:500ms from:input"
        class="rounded-xl border border-sky-200 bg-sky-50/70 p-3"
    >
        @csrf
        @method('PATCH')
        <input type="hidden" name="field" value="{{ $field }}">

        <label for="{{ $inputId }}" class="text-sm font-semibold text-slate-700">{{ $label }}</label>

        @if ($field === 'status')
            <select id="{{ $inputId }}" name="{{ $field }}" class="crm-select-dense mt-2" required autofocus>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected($inputValue === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                @endforeach
            </select>
        @elseif ($field === 'year')
            <input id="{{ $inputId }}" name="{{ $field }}" type="number" min="1900" max="2100" value="{{ $inputValue }}" class="crm-input-dense mt-2" required autofocus>
        @elseif (in_array($field, ['starts_at', 'ends_at'], true))
            <input id="{{ $inputId }}" name="{{ $field }}" type="datetime-local" value="{{ $inputValue }}" class="crm-input-dense mt-2" autofocus>
        @else
            <input id="{{ $inputId }}" name="{{ $field }}" type="text" value="{{ $inputValue }}" class="crm-input-dense mt-2" placeholder="{{ $field === 'name' ? 'Optional display name' : 'Optional location' }}" autofocus>
        @endif

        <x-input-error :messages="$errors->get($field)" class="mt-2" />

        <div class="mt-2 flex items-center gap-2 text-xs text-slate-500">
            <span>Auto-saves as you edit.</span>
            <button
                type="button"
                hx-get="{{ route('events.fields.show', [$eventYear, $field]) }}"
                hx-target="#{{ $fieldId }}"
                hx-swap="outerHTML"
                class="font-semibold text-slate-600 hover:text-slate-950"
            >Cancel</button>
        </div>
    </form>
</div>
