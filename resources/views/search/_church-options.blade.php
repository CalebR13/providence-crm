@if ($showEmptyOption ?? true)
    <button type="button" class="block w-full border-b border-slate-100 px-4 py-3 text-left transition hover:bg-slate-50" data-search-select-option data-value="" data-label="">
        <p class="text-sm font-medium text-slate-700">{{ $emptyLabel }}</p>
        <p class="mt-1 text-xs text-slate-500">Use this when a church is unknown or not applicable.</p>
    </button>
@endif

@forelse ($churches as $church)
    @php
        $location = collect([$church->address_city, $church->address_state])->filter()->join(', ');
        $subtitle = collect([$church->seniorPastor ? 'Pastor '.$church->seniorPastor->full_name : null, $location])->filter()->join(' · ');
    @endphp
    <button type="button" class="block w-full border-b border-slate-100 px-4 py-3 text-left transition last:border-b-0 hover:bg-sky-50 {{ (string) $church->id === (string) $selected ? 'bg-sky-50 text-sky-700' : '' }}" data-search-select-option data-value="{{ $church->id }}" data-label="{{ $church->display_name }}">
        <p class="text-sm font-semibold {{ (string) $church->id === (string) $selected ? 'text-sky-700' : 'text-slate-800' }}">{{ $church->display_name }}</p>
        @if ($subtitle !== '')
            <p class="mt-1 text-xs {{ (string) $church->id === (string) $selected ? 'text-sky-600' : 'text-slate-500' }}">{{ $subtitle }}</p>
        @endif
    </button>
@empty
    <p class="px-4 py-3 text-sm text-slate-500">{{ mb_strlen($query ?? '') < 2 ? 'Type at least 2 letters to search churches.' : 'No churches match this search.' }}</p>
@endforelse
