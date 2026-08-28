@if ($allowEmpty ?? true)
    <button type="button" class="block w-full border-b border-slate-100 px-4 py-3 text-left hover:bg-slate-50" data-search-select-option data-value="" data-label="">
        <p class="text-sm font-medium text-slate-700">{{ $emptyLabel }}</p>
        <p class="mt-1 text-xs text-slate-500">Use this when no person record should be linked.</p>
    </button>
@endif

@forelse ($people as $person)
    @php
        $church = $person->homeChurch;
        $profileSummaries = $person->profileSummaries(auth()->user());
        $subtitle = collect([$person->maiden_name ? 'Maiden name: '.$person->maiden_name : null, $church?->display_name, $church?->seniorPastor ? 'Pastor '.$church->seniorPastor->full_name : null])->filter()->join(' · ');
        $details = collect([
            $church?->display_name,
            $church?->seniorPastor ? 'Pastor '.$church->seniorPastor->full_name : null,
            $person->recruitingProfile?->grade ? 'Grade '.$person->recruitingProfile->grade : null,
        ])->filter()->join(' · ');
    @endphp
    <button type="button" class="block w-full px-4 py-3 text-left hover:bg-sky-50 {{ (string) $person->id === (string) $selected ? 'bg-sky-50 text-sky-700' : '' }}" data-search-select-option data-value="{{ $person->id }}" data-label="{{ $person->full_name }}" data-details="{{ $details }}" data-age="{{ $person->age ? 'Age '.$person->age : '' }}" data-home-church-id="{{ $person->home_church_id }}" data-home-church-name="{{ $church?->display_name }}" data-ministry-role="{{ $person->effectiveMinistryRole() }}" data-ministry-role-label="{{ $person->ministry_role_label }}">
        <span class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-sm font-medium {{ (string) $person->id === (string) $selected ? 'text-sky-700' : 'text-slate-700' }}">{{ $person->full_name }}</span>
            <span class="flex flex-wrap gap-1.5" data-search-select-option-profile-pills>
                @foreach ($profileSummaries as $summary)
                    <x-profile-summary-pill :summary="$summary" />
                @endforeach
            </span>
        </span>
        @if ($subtitle !== '')
            <p class="mt-1 text-xs {{ (string) $person->id === (string) $selected ? 'text-sky-600' : 'text-slate-500' }}">{{ $subtitle }}</p>
        @endif
    </button>
@empty
    <p class="px-4 py-3 text-sm text-slate-500">{{ ($minimumQueryLength ?? 0) > 0 && mb_strlen($query ?? '') < $minimumQueryLength ? 'Type at least '.$minimumQueryLength.' letters to search people.' : 'No people match this search.' }}</p>
@endforelse
