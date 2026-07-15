@php
    $optionClasses = fn ($person) => 'block w-full px-4 py-3 text-left hover:bg-sky-50 '.((string) $person->id === (string) $selected ? 'bg-sky-50 text-sky-700' : '');
    $nameClasses = fn ($person) => 'text-sm font-medium '.((string) $person->id === (string) $selected ? 'text-sky-700' : 'text-slate-700');
    $subtitleClasses = fn ($person) => 'mt-1 text-xs '.((string) $person->id === (string) $selected ? 'text-sky-600' : 'text-slate-500');
    $subtitleFor = function ($person) {
        $church = $person->homeChurch;
        $location = $church ? collect([$church->address_city, $church->address_state])->filter()->join(', ') : '';

        return collect([$person->maiden_name ? 'Maiden name: '.$person->maiden_name : null, $church?->display_name, $church?->seniorPastor ? 'Pastor '.$church->seniorPastor->full_name : null, $location])->filter()->join(' · ');
    };
@endphp

@if (mb_strlen($query) < 2)
    <p class="px-4 py-3 text-sm text-slate-500">Type at least 2 characters to search speakers.</p>
@elseif ($ministryPeople->isNotEmpty())
    @foreach ($ministryPeople as $person)
        @php($subtitle = $subtitleFor($person))
        <button type="button" class="{{ $optionClasses($person) }}" data-search-select-option data-value="{{ $person->id }}" data-label="{{ $person->full_name }}" data-needs-ministry-profile="0">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="{{ $nameClasses($person) }}">{{ $person->full_name }}</p>
                    @if ($subtitle !== '')
                        <p class="{{ $subtitleClasses($person) }}">{{ $subtitle }}</p>
                    @endif
                </div>
                @if ($person->ministry_role_label)
                    <span class="shrink-0 rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700">{{ $person->ministry_role_label }}</span>
                @endif
            </div>
        </button>
    @endforeach
@elseif ($peopleWithoutMinistryProfiles->isNotEmpty())
    <div class="border-b border-slate-100 px-4 py-3">
        <p class="text-sm font-medium text-slate-700">No current ministry-profile speakers found.</p>
        <p class="mt-1 text-xs text-slate-500">Possible people without a ministry profile:</p>
    </div>
    @foreach ($peopleWithoutMinistryProfiles as $person)
        @php($subtitle = $subtitleFor($person))
        <button type="button" class="{{ $optionClasses($person) }}" data-search-select-option data-value="{{ $person->id }}" data-label="{{ $person->full_name }}" data-needs-ministry-profile="1">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="{{ $nameClasses($person) }}">{{ $person->full_name }}</p>
                    @if ($subtitle !== '')
                        <p class="{{ $subtitleClasses($person) }}">{{ $subtitle }}</p>
                    @endif
                </div>
                <span class="shrink-0 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700">Needs ministry role</span>
            </div>
        </button>
    @endforeach
@else
    <p class="px-4 py-3 text-sm text-slate-500">No people match this search.</p>
@endif
