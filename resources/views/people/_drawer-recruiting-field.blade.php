@php
    $editing = $editing ?? false;
    $recruiterOptions = $recruiterOptions ?? collect();
    $fieldId = 'person-field-'.$field;
    $stageLabels = array_flip(App\Models\Person::RECRUITING_ENGAGEMENT_STAGES);
    $gradeLabel = function (int $grade): string {
        $suffix = match ($grade) {
            11, 12, 13 => 'th',
            default => match ($grade % 10) {
                1 => 'st',
                2 => 'nd',
                3 => 'rd',
                default => 'th',
            },
        };

        return $grade.$suffix.' grade';
    };
    $schoolYearStart = array_map('intval', explode('-', App\Models\AppSetting::schoolYearStartsOn()));
    $schoolYearEnd = now()->copy()->month($schoolYearStart[0])->day($schoolYearStart[1])->startOfDay()->lte(now())
        ? now()->year + 1
        : now()->year;
    $gradeYearOptions = collect(range(1, 13))
        ->mapWithKeys(fn (int $grade) => [$schoolYearEnd + 12 - $grade => $gradeLabel($grade)]);
    $normalGradeYears = collect(range(7, 13))
        ->map(fn (int $grade) => $schoolYearEnd + 12 - $grade);
    $gradYearOptions = collect(range($normalGradeYears->max() + 4, $normalGradeYears->min() - 4))
        ->mapWithKeys(fn (int $year) => [$year => $gradeYearOptions->get($year)]);
    $selectedHsGradYear = old('hs_grad_year', $person->effectiveHsGradYear());
    if (filled($selectedHsGradYear) && ! $gradYearOptions->has((int) $selectedHsGradYear)) {
        $gradYearOptions->put((int) $selectedHsGradYear, $gradeYearOptions->get((int) $selectedHsGradYear, 'Current value'));
        $gradYearOptions = $gradYearOptions->sortKeysDesc();
    }
    $fieldMeta = [
        'recruiting_stage' => [
            'label' => 'Stage',
            'value' => $person->recruitingStageLabel(),
            'empty' => 'No Stage',
        ],
        'recruiter' => [
            'label' => 'Recruiter',
            'value' => $person->recruitingProfile?->recruiter?->name ?: 'Unassigned',
            'empty' => 'Unassigned',
        ],
        'hs_grad_year' => [
            'label' => 'High school Grad Year',
            'value' => collect([$person->effectiveHsGradYear(), $person->recruitingProfile?->grade ? $person->recruitingProfile->grade.' grade' : null])->filter()->join(' · ') ?: 'N/A',
            'empty' => 'N/A',
        ],
        'origin' => [
            'label' => 'Origin',
            'value' => $person->effectiveOrigin() ? str($person->effectiveOrigin())->replace('_', ' ')->title() : 'N/A',
            'empty' => 'N/A',
        ],
        'majors_of_interest' => [
            'label' => 'Majors of interest',
            'value' => collect($person->effectiveMajorsOfInterest())->filter()->join(', ') ?: 'N/A',
            'empty' => 'N/A',
        ],
    ][$field];
@endphp

<div id="{{ $fieldId }}" @class([
    'group rounded-xl bg-slate-50 px-3 py-2 transition focus-within:bg-white focus-within:ring-2 focus-within:ring-sky-100',
    'sm:col-span-2' => $field === 'majors_of_interest',
])>
    @if ($editing)
        <form method="POST" action="{{ route('people.drawer.fields.update', [$person, $field]) }}" hx-patch="{{ route('people.drawer.fields.update', [$person, $field]) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="space-y-3">
            @csrf
            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $fieldMeta['label'] }}</p>

            @if ($field === 'recruiting_stage')
                <select id="quick-recruiting-stage" name="engagement_stage" class="crm-select-dense" autofocus>
                    @if ($person->effectiveRecruitingEngagementStage() === null)
                        <option value="" selected disabled>No Stage</option>
                    @endif
                    @foreach (App\Models\Person::RECRUITING_ENGAGEMENT_STAGES as $label => $value)
                        <option value="{{ $value }}" @selected(old('engagement_stage', $person->effectiveRecruitingEngagementStage()) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('engagement_stage')" />
            @elseif ($field === 'recruiter')
                <select id="quick-recruiter" name="recruiter_id" class="crm-select-dense" autofocus>
                    <option value="">Unassigned</option>
                    @foreach ($recruiterOptions as $recruiter)
                        <option value="{{ $recruiter->id }}" @selected((string) old('recruiter_id', $person->effectiveRecruiterId()) === (string) $recruiter->id)>{{ $recruiter->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('recruiter_id')" />
            @elseif ($field === 'hs_grad_year')
                <select id="quick-hs-grad-year" name="hs_grad_year" class="crm-select-dense" autofocus>
                    <option value="">No grad year</option>
                    @foreach ($gradYearOptions as $year => $grade)
                        <option value="{{ $year }}" @selected((string) $selectedHsGradYear === (string) $year)>{{ collect([$year, $grade])->filter()->join(' · ') }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('hs_grad_year')" />
            @elseif ($field === 'origin')
                <select id="quick-origin" name="origin" class="crm-select-dense" autofocus>
                    <option value="">No origin selected</option>
                    @foreach (App\Models\Person::ORIGINS as $origin)
                        <option value="{{ $origin }}" @selected(old('origin', $person->effectiveOrigin()) === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('origin')" />
            @else
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (App\Models\Person::MAJORS_OF_INTEREST as $major)
                        <label class="flex items-start gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs font-medium text-slate-700">
                            <input type="checkbox" name="majors_of_interest[]" value="{{ $major }}" class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(in_array($major, old('majors_of_interest', $person->effectiveMajorsOfInterest()), true))>
                            <span>{{ $major }}</span>
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('majors_of_interest')" />
                <x-input-error :messages="$errors->get('majors_of_interest.*')" />
            @endif

            <div class="flex items-center justify-end gap-2">
                <button type="button" hx-get="{{ route('people.drawer', ['person' => $person, 'snapshot' => 'recruiting']) }}" hx-select="#{{ $fieldId }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">Cancel</button>
                <button type="submit" class="rounded-lg bg-slate-950 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800">Save</button>
            </div>
        </form>
    @else
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0 flex-1">
                <p class="crm-muted">{{ $fieldMeta['label'] }}</p>
                <p @class([
                    'mt-1 font-semibold text-slate-950',
                    'text-slate-500' => $fieldMeta['value'] === $fieldMeta['empty'],
                ])>{{ $fieldMeta['value'] }}</p>
            </div>
            @if ($person->hasActiveRecruitingProfile())
                @if (auth()->user()?->can(App\Support\PermissionCatalog::PEOPLE_EDIT) && auth()->user()?->canEditSegment('recruiting'))<button type="button" hx-get="{{ route('people.drawer.fields.edit', [$person, $field]) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-semibold text-slate-400 opacity-100 transition hover:bg-white hover:text-sky-700 focus:bg-white focus:text-sky-700 focus:outline-none sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100" aria-label="Edit {{ strtolower($fieldMeta['label']) }}">Edit</button>@endif
            @endif
        </div>
    @endif
</div>
