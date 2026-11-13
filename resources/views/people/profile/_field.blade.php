@php
    $editing = $editing ?? false;
    $tagOptions = $tagOptions ?? collect();
    $recruiterOptions = $recruiterOptions ?? collect();
    $fieldId = 'person-profile-field-'.$field;
    $fullAddress = collect([
        $person->address_street,
        collect([$person->address_city, $person->address_state, $person->address_zip])->filter()->join(', '),
    ])->filter()->join("\n");
    $activeTags = $person->tags->filter->isActive()->values();
    $inactiveTags = $person->tags->reject->isActive()->values();
    $unsubscribeFlags = collect($person->unsubscribe ?? [])
        ->map(fn (mixed $value, mixed $key) => is_string($key) ? ($value ? $key : null) : $value)
        ->filter()
        ->values();
    $legacyNotes = $person->getAttribute('notes');
    $currentAffiliation = $person->currentPrimaryAffiliation();
    $currentProfileSelection = $person->hasActiveRecruitingProfile()
        ? 'recruiting'
        : ($person->hasActiveAcademicProfile() ? $person->effectiveStudentStatus() : 'none');
    $fieldLabels = [
        'name' => 'Name',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'maiden_name' => 'Maiden name',
        'legal_first_name' => 'Legal first name',
        'gender' => 'Gender',
        'birthday' => 'Birthday',
        'email' => 'Email',
        'phone' => 'Phone',
        'address' => 'Address',
        'church' => 'Church',
        'spouse' => 'Spouse link',
        'spouse_name_unlisted' => 'Spouse name',
        'tags' => 'Tags',
        'profile_selection' => 'Recruiting / Academic status',
        'recruiting_stage' => 'Stage',
        'recruiter' => 'Recruiter',
        'hs_grad_year' => 'HS grad year',
        'origin' => 'Origin',
        'majors_of_interest' => 'Majors of interest',
        'academic_status' => 'Student status',
        'pbc_grad_year' => 'PBC grad year',
        'major_studied' => 'Major studied',
        'completion_status' => 'Completion status',
        'ministry_role' => 'Ministry role',
        'guest_speaker' => 'Guest speaker details',
        'source_details' => 'Source details',
        'record_flags' => 'Record flags',
        'legacy_notes' => 'Legacy notes',
    ];
    $label = $fieldLabels[$field] ?? str($field)->replace('_', ' ')->title();
@endphp

<div id="{{ $fieldId }}" class="group rounded-xl border border-slate-200 bg-white px-3 py-3 shadow-sm shadow-slate-950/5 transition focus-within:border-sky-200 focus-within:ring-2 focus-within:ring-sky-100">
    @if ($editing)
        <form method="POST" action="{{ route('people.profile.fields.update', [$person, $field]) }}" hx-patch="{{ route('people.profile.fields.update', [$person, $field]) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="space-y-3">
            @csrf
            @method('PATCH')
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $label }}</p>
                <span class="text-[11px] font-semibold text-sky-600">Editing</span>
            </div>

            @switch($field)
                @case('name')
                    <div class="grid gap-2 sm:grid-cols-2">
                        <div>
                            <input name="first_name" type="text" value="{{ old('first_name', $person->first_name) }}" class="crm-input-dense" placeholder="First name" required autofocus>
                            <x-input-error :messages="$errors->get('first_name')" />
                        </div>
                        <div>
                            <input name="last_name" type="text" value="{{ old('last_name', $person->last_name) }}" class="crm-input-dense" placeholder="Last name" required>
                            <x-input-error :messages="$errors->get('last_name')" />
                        </div>
                    </div>
                    @break

                @case('first_name')
                    <input name="first_name" type="text" value="{{ old('first_name', $person->first_name) }}" class="crm-input-dense" required autofocus>
                    <x-input-error :messages="$errors->get('first_name')" />
                    @break

                @case('last_name')
                    <input name="last_name" type="text" value="{{ old('last_name', $person->last_name) }}" class="crm-input-dense" required autofocus>
                    <x-input-error :messages="$errors->get('last_name')" />
                    @break

                @case('legal_first_name')
                    <input name="legal_first_name" type="text" value="{{ old('legal_first_name', $person->legal_first_name) }}" class="crm-input-dense" placeholder="Same as first name" autofocus>
                    <x-input-error :messages="$errors->get('legal_first_name')" />
                    @break

                @case('maiden_name')
                    <input name="maiden_name" type="text" value="{{ old('maiden_name', $person->maiden_name) }}" class="crm-input-dense" placeholder="No maiden name" autofocus>
                    <x-input-error :messages="$errors->get('maiden_name')" />
                    @break

                @case('gender')
                    <select name="gender" class="crm-select-dense" autofocus>
                        <option value="">Unknown</option>
                        @foreach (App\Models\Person::GENDERS as $gender)
                            <option value="{{ $gender }}" @selected(old('gender', $person->gender) === $gender)>{{ str($gender)->title() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('gender')" />
                    @break

                @case('birthday')
                    <input name="birthday" type="date" value="{{ old('birthday', optional($person->birthday)->format('Y-m-d')) }}" class="crm-input-dense" autofocus>
                    <x-input-error :messages="$errors->get('birthday')" />
                    @break

                @case('email')
                    <input name="email" type="email" value="{{ old('email', $person->email) }}" class="crm-input-dense" placeholder="name@example.com" autofocus>
                    <x-input-error :messages="$errors->get('email')" />
                    @break

                @case('phone')
                    @include('people._phone-fields', ['person' => $person, 'idPrefix' => 'profile-'.$person->id])
                    @break

                @case('address')
                    <div class="grid gap-2 sm:grid-cols-6">
                        <div class="sm:col-span-6"><input name="address_street" type="text" value="{{ old('address_street', $person->address_street) }}" class="crm-input-dense" placeholder="Street" autofocus></div>
                        <div class="sm:col-span-3"><input name="address_city" type="text" value="{{ old('address_city', $person->address_city) }}" class="crm-input-dense" placeholder="City"></div>
                        <div class="sm:col-span-1"><input name="address_state" type="text" maxlength="2" value="{{ old('address_state', $person->address_state) }}" class="crm-input-dense uppercase" placeholder="ST"></div>
                        <div class="sm:col-span-2"><input name="address_zip" type="text" value="{{ old('address_zip', $person->address_zip) }}" class="crm-input-dense" placeholder="Zip"></div>
                    </div>
                    <x-input-error :messages="$errors->get('address_street')" />
                    <x-input-error :messages="$errors->get('address_city')" />
                    <x-input-error :messages="$errors->get('address_state')" />
                    <x-input-error :messages="$errors->get('address_zip')" />
                    @break

                @case('church')
                    <x-church-search-select name="home_church_id" label="Primary church" :selected="old('home_church_id', $person->home_church_id)" empty-option="Unknown / No Church" :dense="true" :search-on-focus="false" :show-label="false" />
                    @include('people.profile._history-fields')
                    @break

                @case('spouse')
                    <x-person-search-select name="spouse_id" label="Spouse link" :selected="old('spouse_id', $person->spouse_id)" :exclude-id="$person->id" empty-option="No linked spouse" :dense="true" />
                    <x-input-error :messages="$errors->get('spouse_id')" />
                    @break

                @case('spouse_name_unlisted')
                    <input name="spouse_name_unlisted" type="text" value="{{ old('spouse_name_unlisted', $person->spouse_name_unlisted) }}" class="crm-input-dense" placeholder="No unlisted spouse name" autofocus>
                    <x-input-error :messages="$errors->get('spouse_name_unlisted')" />
                    @break

                @case('tags')
                    <x-multi-select-combobox name="tag_ids" label="Tags" :options="$tagOptions->map(fn ($tag) => ['value' => $tag->id, 'label' => $tag->name.($tag->isActive() ? '' : ' (Inactive)')])->all()" :selected="old('tag_ids', $person->tags->pluck('id')->all())" placeholder="Search tags..." empty-text="No tags match this search." :show-label="false" />
                    <x-input-error :messages="$errors->get('tag_ids')" />
                    <x-input-error :messages="$errors->get('tag_ids.*')" />
                    @break

                @case('profile_selection')
                    <select name="profile_selection" class="crm-select-dense" autofocus>
                        <option value="none" @selected(old('profile_selection', $currentProfileSelection) === 'none')>No active recruiting or academic profile</option>
                        <option value="recruiting" @selected(old('profile_selection', $currentProfileSelection) === 'recruiting')>Recruiting profile</option>
                        <option value="application_submitted" @selected(old('profile_selection', $currentProfileSelection) === 'application_submitted')>Onboarding</option>
                        <option value="current_student" @selected(old('profile_selection', $currentProfileSelection) === 'current_student')>Current student</option>
                        <option value="alumni" @selected(old('profile_selection', $currentProfileSelection) === 'alumni')>Alumni</option>
                        <option value="former_student" @selected(old('profile_selection', $currentProfileSelection) === 'former_student')>Former student</option>
                    </select>
                    <x-input-error :messages="$errors->get('profile_selection')" />
                    @break

                @case('recruiting_stage')
                    <select name="engagement_stage" class="crm-select-dense" autofocus>
                        @foreach (App\Models\Person::RECRUITING_ENGAGEMENT_STAGES as $stageLabel => $stageValue)
                            <option value="{{ $stageValue }}" @selected(old('engagement_stage', $person->effectiveRecruitingEngagementStage()) === $stageValue)>{{ $stageLabel }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('engagement_stage')" />
                    @break

                @case('recruiter')
                    <select name="recruiter_id" class="crm-select-dense" autofocus>
                        <option value="">Unassigned</option>
                        @foreach ($recruiterOptions as $recruiter)
                            <option value="{{ $recruiter->id }}" @selected((string) old('recruiter_id', $person->effectiveRecruiterId()) === (string) $recruiter->id)>{{ $recruiter->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('recruiter_id')" />
                    @break

                @case('hs_grad_year')
                    <input name="hs_grad_year" type="number" min="1900" max="2100" value="{{ old('hs_grad_year', $person->effectiveHsGradYear()) }}" class="crm-input-dense" placeholder="No grad year" autofocus>
                    <x-input-error :messages="$errors->get('hs_grad_year')" />
                    @break

                @case('origin')
                    <select name="origin" class="crm-select-dense" autofocus>
                        <option value="">No origin selected</option>
                        @foreach (App\Models\Person::ORIGINS as $origin)
                            <option value="{{ $origin }}" @selected(old('origin', $person->effectiveOrigin()) === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('origin')" />
                    @break

                @case('majors_of_interest')
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (App\Models\Person::MAJORS_OF_INTEREST as $major)
                            <label class="flex items-start gap-2 rounded-lg border border-slate-200 px-2.5 py-2 text-xs font-medium text-slate-700">
                                <input type="checkbox" name="majors_of_interest[]" value="{{ $major }}" class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(in_array($major, old('majors_of_interest', $person->effectiveMajorsOfInterest()), true))>
                                <span>{{ $major }}</span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('majors_of_interest')" />
                    <x-input-error :messages="$errors->get('majors_of_interest.*')" />
                    @break

                @case('academic_status')
                    <select name="student_status" class="crm-select-dense" autofocus>
                        @foreach (['application_submitted' => 'Onboarding', 'current_student' => 'Current student', 'alumni' => 'Alumni', 'former_student' => 'Former student'] as $value => $statusLabel)
                            <option value="{{ $value }}" @selected(old('student_status', $person->effectiveStudentStatus()) === $value)>{{ $statusLabel }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('student_status')" />
                    @break

                @case('pbc_grad_year')
                    <input name="pbc_grad_year" type="number" min="1900" max="2100" value="{{ old('pbc_grad_year', $person->effectivePbcGradYear()) }}" class="crm-input-dense" placeholder="No PBC grad year" autofocus>
                    <x-input-error :messages="$errors->get('pbc_grad_year')" />
                    @break

                @case('major_studied')
                    <select name="major_studied" class="crm-select-dense" autofocus>
                        <option value="">No major selected</option>
                        @foreach (App\Models\Person::MAJORS_OF_INTEREST as $major)
                            <option value="{{ $major }}" @selected(old('major_studied', $person->effectiveMajorStudied()) === $major)>{{ $major }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('major_studied')" />
                    @break

                @case('completion_status')
                    <select name="completion_status" class="crm-select-dense" autofocus>
                        <option value="">No completion status</option>
                        @foreach (App\Models\Person::COMPLETION_STATUSES as $status)
                            <option value="{{ $status }}" @selected(old('completion_status', $person->effectiveCompletionStatus()) === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('completion_status')" />
                    @break

                @case('ministry_role')
                    <select name="ministry_role" class="crm-select-dense" autofocus>
                        <option value="">Unknown / No ministry role</option>
                        @foreach (App\Models\Person::MINISTRY_ROLE_OPTIONS as $value => $roleLabel)
                            <option value="{{ $value }}" @selected(old('ministry_role', $person->effectiveMinistryRole()) === $value)>{{ $roleLabel }}</option>
                        @endforeach
                    </select>
                    @include('people.profile._history-fields')
                    <x-input-error :messages="$errors->get('ministry_role')" />
                    @break

                @case('guest_speaker')
                    <div class="grid gap-2 sm:grid-cols-2">
                        <input name="shirt_size" type="text" value="{{ old('shirt_size', $person->guestSpeakerProfile?->shirt_size) }}" class="crm-input-dense" placeholder="Shirt size" autofocus>
                        <input name="headshot_path" type="text" value="{{ old('headshot_path', $person->guestSpeakerProfile?->headshot_path) }}" class="crm-input-dense" placeholder="Headshot path or URL">
                        <textarea name="snack_preferences" class="min-h-20 rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500 sm:col-span-2" placeholder="Snack preferences">{{ old('snack_preferences', $person->guestSpeakerProfile?->snack_preferences) }}</textarea>
                        <textarea name="bio" class="min-h-28 rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500 sm:col-span-2" placeholder="Speaker bio">{{ old('bio', $person->guestSpeakerProfile?->bio) }}</textarea>
                    </div>
                    @break

                @case('source_details')
                    <div class="grid gap-2">
                        <input name="submitted_by" type="text" value="{{ old('submitted_by', $person->submitted_by) }}" class="crm-input-dense" placeholder="Submitted by" autofocus>
                        <input name="nationality" type="text" value="{{ old('nationality', $person->nationality) }}" class="crm-input-dense" placeholder="Nationality">
                        <input name="card_photo_url" type="url" value="{{ old('card_photo_url', $person->card_photo_url) }}" class="crm-input-dense" placeholder="Card photo URL">
                    </div>
                    <x-input-error :messages="$errors->get('card_photo_url')" />
                    @break

                @case('record_flags')
                    <div class="space-y-3">
                        <div class="grid gap-2 sm:grid-cols-3">
                            <label class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-700"><input type="hidden" name="mailing_list" value="0"><input type="checkbox" name="mailing_list" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('mailing_list', $person->mailing_list))> Mailing list</label>
                            <label class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-700"><input type="hidden" name="is_minor" value="0"><input type="checkbox" name="is_minor" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('is_minor', $person->is_minor))> Minor</label>
                            <label class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-700"><input type="hidden" name="searchable" value="0"><input type="checkbox" name="searchable" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('searchable', $person->searchable))> Searchable</label>
                        </div>
                        <select name="visibility" class="crm-select-dense">
                            @foreach (collect(['normal' => 'Normal', 'hidden' => 'Hidden', 'private' => 'Private'])->when($person->visibility && ! in_array($person->visibility, ['normal', 'hidden', 'private'], true), fn ($options) => $options->put($person->visibility, str($person->visibility)->title())) as $value => $visibilityLabel)
                                <option value="{{ $value }}" @selected(old('visibility', $person->visibility ?: 'normal') === $value)>{{ $visibilityLabel }}</option>
                            @endforeach
                        </select>
                        <textarea name="unsubscribe_flags" class="min-h-20 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500" placeholder="Comma-separated unsubscribe flags">{{ old('unsubscribe_flags', $unsubscribeFlags->join(', ')) }}</textarea>
                    </div>
                    @break

                @case('legacy_notes')
                    <textarea name="notes" class="min-h-32 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500" placeholder="Legacy note text">{{ old('notes', $legacyNotes) }}</textarea>
                    <x-input-error :messages="$errors->get('notes')" />
                    @break
            @endswitch

            <div class="flex items-center justify-end gap-2">
                <button type="button" hx-get="{{ route('people.show', $person) }}" hx-select="#{{ $fieldId }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">Cancel</button>
                <button type="submit" class="rounded-lg bg-slate-950 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800">Save</button>
            </div>
        </form>
    @else
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <p class="text-xs font-medium text-slate-500">{{ $label }}</p>
                <div class="mt-1 text-sm font-semibold text-slate-950">
                    @switch($field)
                        @case('first_name') {{ $person->first_name ?: 'N/A' }} @break
                        @case('name') {{ $person->full_name ?: 'N/A' }} @break
                        @case('last_name') {{ $person->last_name ?: 'N/A' }} @break
                        @case('legal_first_name') <span @class(['text-slate-500' => ! $person->legal_first_name])>{{ $person->legal_first_name ?: 'Same as first name' }}</span> @break
                        @case('maiden_name') <span @class(['text-slate-500' => ! $person->maiden_name])>{{ $person->maiden_name ?: 'N/A' }}</span> @break
                        @case('gender') <span @class(['text-slate-500' => ! $person->gender])>{{ $person->gender ? str($person->gender)->title() : 'N/A' }}</span> @break
                        @case('birthday') <span @class(['text-slate-500' => ! $person->birthday])>{{ optional($person->birthday)->format('M j, Y') ?: 'N/A' }}{{ $person->age ? ' · age '.$person->age : '' }}</span> @break
                        @case('email') <span @class(['break-words', 'text-slate-500' => ! $person->email])>{{ $person->email ?: 'No email' }}</span> @break
                        @case('phone')
                            @if ($person->hasTypedPhones())
                                <div class="space-y-1">
                                    @if ($person->mobile_phone)
                                        <p><a href="tel:{{ $person->mobile_phone }}" class="text-sky-700 hover:text-sky-900">{{ $person->formatted_mobile_phone }}</a> <span class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Cell</span>@if ($person->home_phone && $person->preferred_phone_type === 'mobile') <span role="img" aria-label="Preferred" title="Preferred" class="ml-1 inline-flex align-middle text-emerald-700"><x-lucide-star class="h-3 w-3 fill-current" /></span>@endif</p>
                                    @endif
                                    @if ($person->home_phone)
                                        <p><a href="tel:{{ $person->home_phone }}" class="text-sky-700 hover:text-sky-900">{{ $person->formatted_home_phone }}</a> <span class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Home</span>@if ($person->mobile_phone && $person->preferred_phone_type === 'home') <span role="img" aria-label="Preferred" title="Preferred" class="ml-1 inline-flex align-middle text-emerald-700"><x-lucide-star class="h-3 w-3 fill-current" /></span>@endif</p>
                                    @endif
                                </div>
                            @elseif ($person->isPhoneUnclassified())
                                <p><a href="tel:{{ $person->phone }}" class="text-sky-700 hover:text-sky-900">{{ $person->formatted_phone }}</a></p>
                            @else
                                <span class="text-slate-500">No phone</span>
                            @endif
                            @break
                        @case('address') <span @class(['whitespace-pre-line', 'text-slate-500' => ! $fullAddress])>{{ $fullAddress ?: 'No address' }}</span> @break
                        @case('church')
                            @if ($person->homeChurch)
                                <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="text-sky-700 hover:text-sky-800">{{ $person->homeChurch->display_name }}</a>
                                @if ($person->homeChurch->seniorPastor)
                                    <span class="mt-1 block text-xs font-medium text-slate-600">Pastor: <a href="{{ route('people.show', $person->homeChurch->seniorPastor) }}" hx-get="{{ route('people.drawer', $person->homeChurch->seniorPastor) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->homeChurch->seniorPastor->id }}" class="text-sky-700 hover:text-sky-800">{{ $person->homeChurch->seniorPastor->full_name }}</a></span>
                                @elseif ($person->homeChurch->pastor)
                                    <span class="mt-1 block text-xs font-medium text-slate-600">Pastor: {{ $person->homeChurch->pastor }}</span>
                                @endif
                                @if ($person->homeChurch->formatted_phone)
                                    <a href="tel:{{ $person->homeChurch->phone }}" class="mt-1 block text-xs font-medium text-slate-600 hover:text-sky-700">Church phone: {{ $person->homeChurch->formatted_phone }}</a>
                                @endif
                                @if ($currentAffiliation?->started_at)
                                    <span class="block text-xs font-medium text-emerald-700">Since {{ $currentAffiliation->started_at_label }}{{ $currentAffiliation->tenureLabel() ? ' · '.$currentAffiliation->tenureLabel() : '' }}</span>
                                @endif
                            @else
                                <span class="text-slate-500">No church</span>
                            @endif
                            @break
                        @case('spouse')
                            @if ($person->spouse)
                                <a href="{{ route('people.show', $person->spouse) }}" hx-get="{{ route('people.drawer', $person->spouse) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->spouse->id }}" class="text-sky-700 hover:text-sky-800">{{ $person->spouse->full_name }}</a>
                            @else
                                <span class="text-slate-500">No linked spouse</span>
                            @endif
                            @break
                        @case('spouse_name_unlisted') <span @class(['text-slate-500' => ! $person->spouse_name_unlisted])>{{ $person->spouse_name_unlisted ?: 'N/A' }}</span> @break
                        @case('tags')
                            <div class="flex flex-wrap gap-1.5">
                                @forelse ($activeTags as $tag)
                                    <span class="rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700 ring-1 ring-sky-100">{{ $tag->name }}</span>
                                @empty
                                    <span class="text-slate-500">No active tags</span>
                                @endforelse
                                @if ($inactiveTags->isNotEmpty())
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-500 ring-1 ring-slate-200">{{ $inactiveTags->count() }} inactive</span>
                                @endif
                            </div>
                            @break
                        @case('profile_selection') {{ $currentProfileSelection === 'recruiting' ? 'Recruiting profile' : ($currentProfileSelection === 'none' ? 'No active recruiting or academic profile' : App\Models\Person::studentStatusLabel($currentProfileSelection)) }} @break
                        @case('recruiting_stage') <span @class(['text-slate-500' => ! $person->recruitingProfile])>{{ $person->recruitingStageLabel() ?: 'N/A' }}</span> @break
                        @case('recruiter') <span @class(['text-slate-500' => ! $person->recruitingProfile?->recruiter])>{{ $person->recruitingProfile?->recruiter?->name ?: 'Unassigned' }}</span> @break
                        @case('hs_grad_year') <span @class(['text-slate-500' => ! $person->effectiveHsGradYear()])>{{ $person->effectiveHsGradYear() ?: 'N/A' }}{{ $person->recruitingProfile?->grade ? ' · '.$person->recruitingProfile->grade.' grade' : '' }}</span> @break
                        @case('origin') <span @class(['text-slate-500' => ! $person->effectiveOrigin()])>{{ $person->effectiveOrigin() ? str($person->effectiveOrigin())->replace('_', ' ')->title() : 'N/A' }}</span> @break
                        @case('majors_of_interest') <span @class(['text-slate-500' => collect($person->effectiveMajorsOfInterest())->isEmpty()])>{{ collect($person->effectiveMajorsOfInterest())->join(', ') ?: 'N/A' }}</span> @break
                        @case('academic_status') <span @class(['text-slate-500' => ! $person->effectiveStudentStatus()])>{{ App\Models\Person::studentStatusLabel($person->effectiveStudentStatus()) }}</span> @break
                        @case('pbc_grad_year') <span @class(['text-slate-500' => ! $person->effectivePbcGradYear()])>{{ $person->effectivePbcGradYear() ?: 'N/A' }}</span> @break
                        @case('major_studied') <span @class(['text-slate-500' => ! $person->effectiveMajorStudied()])>{{ $person->effectiveMajorStudied() ?: 'N/A' }}</span> @break
                        @case('completion_status') <span @class(['text-slate-500' => ! $person->effectiveCompletionStatus()])>{{ $person->effectiveCompletionStatus() ? str($person->effectiveCompletionStatus())->replace('_', ' ')->title() : 'N/A' }}</span> @break
                        @case('ministry_role') <span @class(['text-slate-500' => ! $person->effectiveMinistryRole()])>{{ $person->ministry_role_label ?: 'Member / no ministry role' }}</span> @break
                        @case('guest_speaker')
                            <div class="space-y-0.5 text-sm">
                                <p>Shirt: <span @class(['text-slate-500' => ! $person->guestSpeakerProfile?->shirt_size])>{{ $person->guestSpeakerProfile?->shirt_size ?: 'N/A' }}</span></p>
                                <p>Snacks: <span @class(['text-slate-500' => ! $person->guestSpeakerProfile?->snack_preferences])>{{ $person->guestSpeakerProfile?->snack_preferences ?: 'N/A' }}</span></p>
                                @if ($person->guestSpeakerProfile?->bio)<p class="line-clamp-2 font-medium text-slate-700">{{ $person->guestSpeakerProfile->bio }}</p>@endif
                            </div>
                            @break
                        @case('source_details')
                            <div class="space-y-0.5 text-sm">
                                <p>Submitted by: <span @class(['text-slate-500' => ! $person->submitted_by])>{{ $person->submitted_by ?: 'N/A' }}</span></p>
                                <p>Nationality: <span @class(['text-slate-500' => ! $person->nationality])>{{ $person->nationality ?: 'N/A' }}</span></p>
                                <p>Photo URL: <span @class(['break-all', 'text-slate-500' => ! $person->card_photo_url])>{{ $person->card_photo_url ?: 'N/A' }}</span></p>
                            </div>
                            @break
                        @case('record_flags')
                            <div class="flex flex-wrap gap-1.5">
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $person->mailing_list ? 'Mailing list' : 'Not mailing list' }}</span>
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $person->is_minor ? 'Minor' : 'Adult / not marked minor' }}</span>
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $person->searchable ? 'Searchable' : 'Not searchable' }}</span>
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ str($person->visibility ?: 'normal')->title() }}</span>
                                @if ($unsubscribeFlags->isNotEmpty())<span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700 ring-1 ring-amber-100">Unsubscribed: {{ $unsubscribeFlags->join(', ') }}</span>@endif
                            </div>
                            @break
                        @case('legacy_notes') <span @class(['block whitespace-pre-line font-medium text-slate-700', 'text-slate-500' => blank($legacyNotes)])>{{ $legacyNotes ?: 'No legacy note text' }}</span> @break
                    @endswitch
                </div>
            </div>
            @if ($field === 'church')
                <button type="button" hx-get="{{ route('people.profile.church.modal.edit', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-semibold text-slate-400 opacity-100 transition hover:bg-slate-100 hover:text-sky-700 focus:bg-slate-100 focus:text-sky-700 focus:outline-none sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100" aria-label="Change church">Change</button>
            @else
                @php
                    $editScope = match ($field) {
                        'recruiting_stage', 'recruiter', 'hs_grad_year', 'origin', 'majors_of_interest', 'recruiting_tags' => 'recruiting',
                        'academic_status', 'pbc_grad_year', 'major_studied', 'completion_status' => 'academic',
                        'ministry_role' => 'ministry',
                        'guest_speaker' => 'guest_speakers',
                        default => null,
                    };
                    $canEditField = auth()->user()?->can(App\Support\PermissionCatalog::PEOPLE_EDIT)
                        && (! $editScope || auth()->user()?->canEditSegment($editScope));
                @endphp
                @if ($canEditField)<button type="button" hx-get="{{ route('people.profile.fields.edit', [$person, $field]) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-semibold text-slate-400 opacity-100 transition hover:bg-slate-100 hover:text-sky-700 focus:bg-slate-100 hover:text-sky-700 focus:outline-none sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100" aria-label="Edit {{ strtolower($label) }}">Edit</button>@endif
            @endif
        </div>
    @endif
</div>
