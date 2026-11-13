@csrf

@php
    $profileContext ??= null;
    $selectedMajors = collect(old('majors_of_interest', $person->effectiveMajorsOfInterest()))->values()->all();
    $defaultProfileSelection = $profileContext === 'academic' ? 'application_submitted' : ($person->hasActiveAcademicProfile()
        ? $person->effectiveStudentStatus()
        : ($person->hasActiveRecruitingProfile() ? 'recruiting' : 'none'));
    $selectedProfile = old('profile_selection', $defaultProfileSelection);
    $currentUser = auth()->user();
    $canEditRecruitingProfile = $currentUser?->canEditSegment('recruiting');
    $canEditAcademicProfile = $currentUser?->canEditSegment('academic');
    $canEditMinistryProfile = $currentUser?->canEditSegment('ministry');
    $canEditGuestSpeakerProfile = $currentUser?->canEditSegment('guest_speakers');
@endphp

@if ($profileContext ?? null)
    <input type="hidden" name="profile_context" value="{{ $profileContext }}">
@endif

<div
    x-data="personProfiles(true, @js($selectedProfile), @js((string) $person->home_church_id), @js($person->effectiveMinistryRole()), @js((string) old('home_church_id', $person->home_church_id)), @js(old('ministry_role', $person->effectiveMinistryRole())))"
    @search-select-selected="if ($event.detail.name === 'home_church_id') selectedChurchId = String($event.detail.value ?? '')"
    class="space-y-8"
>
    <section class="space-y-6">
        <div class="flex items-start gap-4 rounded-3xl border border-slate-200 bg-slate-50 px-5 py-5">
            <div @class([
                'flex h-20 w-20 items-center justify-center rounded-full text-xl font-semibold text-white shadow-sm',
                'bg-sky-600' => old('gender', $person->gender) === 'male',
                'bg-pink-500' => old('gender', $person->gender) === 'female',
                'bg-slate-500' => ! in_array(old('gender', $person->gender), ['male', 'female'], true),
            ])>
                {{ strtoupper(substr(old('first_name', $person->first_name ?: 'P'), 0, 1).substr(old('last_name', $person->last_name ?: ''), 0, 1)) }}
            </div>
            <div>
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Personal Information</p>
                <p class="mt-2 text-sm text-slate-600">Profile photo is a placeholder for now. Church and contact details live here for every person.</p>
            </div>
        </div>

        <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
            <div>
                <x-input-label for="first_name" :value="'First name'" />
                <input id="first_name" name="first_name" type="text" value="{{ old('first_name', $person->first_name) }}" class="crm-input" required>
                <x-input-error :messages="$errors->get('first_name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="last_name" :value="'Last name'" />
                <input id="last_name" name="last_name" type="text" value="{{ old('last_name', $person->last_name) }}" class="crm-input" required>
                <x-input-error :messages="$errors->get('last_name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="legal_first_name" :value="'Legal first name (only if different)'" />
                <input id="legal_first_name" name="legal_first_name" type="text" value="{{ old('legal_first_name', $person->legal_first_name) }}" class="crm-input">
                <x-input-error :messages="$errors->get('legal_first_name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="maiden_name" :value="'Maiden name'" />
                <input id="maiden_name" name="maiden_name" type="text" value="{{ old('maiden_name', $person->maiden_name) }}" class="crm-input">
                <x-input-error :messages="$errors->get('maiden_name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="gender" :value="'Gender'" />
                <select id="gender" name="gender" class="crm-select">
                    <option value="">Select gender</option>
                    @foreach ($genders as $gender)
                        <option value="{{ $gender }}" @selected(old('gender', $person->gender) === $gender)>{{ str($gender)->title() }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('gender')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="birthday" :value="'Birthday'" />
                <input id="birthday" name="birthday" type="date" value="{{ old('birthday', optional($person->birthday)->format('Y-m-d')) }}" class="crm-input">
                <x-input-error :messages="$errors->get('birthday')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="email" :value="'Email'" />
                <input id="email" name="email" type="email" value="{{ old('email', $person->email) }}" class="crm-input">
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>

            <div class="md:col-span-2 xl:col-span-2">
                @include('people._phone-fields', ['person' => $person, 'idPrefix' => 'person-form'])
            </div>

            <div class="xl:col-span-2">
                <x-church-search-select
                    name="home_church_id"
                    label="Church"
                    :selected="old('home_church_id', $person->home_church_id)"
                    empty-option="Unknown / No Church"
                    :create-url="route('churches.create')"
                />
            </div>

            @if ($canEditMinistryProfile)
                <div>
                    <x-input-label for="ministry_role" :value="'Ministry role'" />
                    <select id="ministry_role" name="ministry_role" class="crm-select" x-model="selectedMinistryRole" @required(($profileContext ?? null) === 'ministry')>
                        <option value="">Unknown / No Ministry Role</option>
                        @foreach ($ministryRoleOptions as $value => $label)
                            <option value="{{ $value }}" @selected(old('ministry_role', $person->effectiveMinistryRole()) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('ministry_role')" class="mt-2" />
                </div>
            @endif

            <div class="xl:col-span-2">
                <x-person-search-select
                    name="spouse_id"
                    label="Spouse link"
                    :selected="old('spouse_id', $person->spouse_id)"
                    :exclude-id="$person->id"
                    empty-option="No linked spouse"
                />
            </div>

            <div>
                <x-input-label for="spouse_name_unlisted" :value="'Spouse name (unlisted)'" />
                <input id="spouse_name_unlisted" name="spouse_name_unlisted" type="text" value="{{ old('spouse_name_unlisted', $person->spouse_name_unlisted) }}" class="crm-input">
                <x-input-error :messages="$errors->get('spouse_name_unlisted')" class="mt-2" />
            </div>

            <div class="md:col-span-2">
                <x-input-label for="address_street" :value="'Street'" />
                <input id="address_street" name="address_street" type="text" value="{{ old('address_street', $person->address_street) }}" class="crm-input">
                <x-input-error :messages="$errors->get('address_street')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="address_city" :value="'City'" />
                <input id="address_city" name="address_city" type="text" value="{{ old('address_city', $person->address_city) }}" class="crm-input">
                <x-input-error :messages="$errors->get('address_city')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="address_state" :value="'State'" />
                <input id="address_state" name="address_state" type="text" maxlength="2" value="{{ old('address_state', $person->address_state) }}" class="crm-input uppercase">
                <x-input-error :messages="$errors->get('address_state')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="address_zip" :value="'Zip'" />
                <input id="address_zip" name="address_zip" type="text" value="{{ old('address_zip', $person->address_zip) }}" class="crm-input">
                <x-input-error :messages="$errors->get('address_zip')" class="mt-2" />
            </div>

        </div>
    </section>

    <section x-show="affiliationChanged()" x-transition class="space-y-5 rounded-3xl border border-amber-200 bg-amber-50/70 px-6 py-6" style="display: none;">
        <div class="flex items-start gap-3">
            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-amber-700 ring-1 ring-amber-200"><x-lucide-history class="h-5 w-5" /></span>
            <div>
                <p class="text-sm font-semibold uppercase tracking-[0.18em] text-amber-700">Church / Role Change</p>
                <p class="mt-1 text-sm text-amber-900">Tell us whether this is fixing a record or preserving ministry history.</p>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-2">
            <label class="rounded-2xl border border-amber-200 bg-white px-4 py-3 text-sm shadow-sm">
                <input type="radio" name="affiliation_change_mode" value="correction" class="mr-2 border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('affiliation_change_mode', 'correction') !== 'history')>
                <span class="font-semibold text-slate-950">Correcting a mistake</span>
                <span class="mt-1 block text-xs text-slate-500">Replace the current church/role. Do not keep the previous value in history.</span>
            </label>
            <label class="rounded-2xl border border-amber-200 bg-white px-4 py-3 text-sm shadow-sm">
                <input type="radio" name="affiliation_change_mode" value="history" class="mr-2 border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('affiliation_change_mode') === 'history')>
                <span class="font-semibold text-slate-950">This is a real change</span>
                <span class="mt-1 block text-xs text-slate-500">End the previous church/role and begin a new ministry history record.</span>
            </label>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-2xl border border-amber-100 bg-white px-4 py-4">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">New start date</p>
                <p class="mt-1 text-xs text-slate-500">Use only the parts you know.</p>
                <div class="mt-3 grid grid-cols-3 gap-2">
                    <input name="affiliation_started_year" type="number" min="1800" max="2200" value="{{ old('affiliation_started_year') }}" placeholder="Year" class="crm-input-dense">
                    <select name="affiliation_started_month" class="crm-select-dense">
                        <option value="">Month</option>
                        @foreach (range(1, 12) as $month)
                            <option value="{{ $month }}" @selected((string) old('affiliation_started_month') === (string) $month)>{{ \Illuminate\Support\Carbon::create(null, $month)->format('M') }}</option>
                        @endforeach
                    </select>
                    <input name="affiliation_started_day" type="number" min="1" max="31" value="{{ old('affiliation_started_day') }}" placeholder="Day" class="crm-input-dense">
                </div>
            </div>

            <div class="rounded-2xl border border-amber-100 bg-white px-4 py-4">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Previous end date</p>
                <p class="mt-1 text-xs text-slate-500">Defaults to the new start date when left blank.</p>
                <label class="mt-3 flex items-center gap-2 text-xs font-semibold text-slate-600">
                    <input type="checkbox" name="previous_affiliation_ended_unknown" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('previous_affiliation_ended_unknown'))>
                    Leave previous end date unknown
                </label>
                <div class="mt-3 grid grid-cols-3 gap-2">
                    <input name="previous_affiliation_ended_year" type="number" min="1800" max="2200" value="{{ old('previous_affiliation_ended_year') }}" placeholder="Year" class="crm-input-dense">
                    <select name="previous_affiliation_ended_month" class="crm-select-dense">
                        <option value="">Month</option>
                        @foreach (range(1, 12) as $month)
                            <option value="{{ $month }}" @selected((string) old('previous_affiliation_ended_month') === (string) $month)>{{ \Illuminate\Support\Carbon::create(null, $month)->format('M') }}</option>
                        @endforeach
                    </select>
                    <input name="previous_affiliation_ended_day" type="number" min="1" max="31" value="{{ old('previous_affiliation_ended_day') }}" placeholder="Day" class="crm-input-dense">
                </div>
            </div>
        </div>
    </section>

    @if ($canEditRecruitingProfile || $canEditAcademicProfile)
    <section class="space-y-6 rounded-3xl border border-slate-200 px-6 py-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Recruiting And Academic Profiles</p>
                <p class="mt-2 text-sm text-slate-600">Select the person’s active recruiting or academic profile. Recruiting stage and academic status are saved separately.</p>
            </div>
            <div class="sm:text-right">
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Last engagement</p>
                <p class="mt-1 text-sm font-medium text-slate-700">{{ optional($person->last_engagement_at)->format('M j, Y') ?: 'No engagement yet' }}</p>
            </div>
        </div>

        <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
            <div>
                <x-input-label for="profile_selection" :value="'Profile selection'" />
                <select id="profile_selection" name="profile_selection" class="crm-select" x-model="profileStatus">
                    <option value="none">No active recruiting or academic profile</option>
                    @if ($canEditRecruitingProfile)
                        <option value="recruiting" @selected($selectedProfile === 'recruiting')>Recruiting profile</option>
                    @endif
                    @if ($canEditAcademicProfile)
                        <option value="application_submitted" @selected($selectedProfile === 'application_submitted')>Onboarding</option>
                        <option value="current_student" @selected($selectedProfile === 'current_student')>Current student</option>
                        <option value="alumni" @selected($selectedProfile === 'alumni')>Alumni</option>
                        <option value="former_student" @selected($selectedProfile === 'former_student')>Former student</option>
                    @endif
                </select>
                <x-input-error :messages="$errors->get('profile_selection')" class="mt-2" />
            </div>

            @if ($canEditRecruitingProfile)
            <template x-if="isRecruitingStatus()">
                <div class="contents">
                    <div>
                        <x-input-label for="hs_grad_year" :value="'HS Grad Year'" />
                        <input id="hs_grad_year" name="hs_grad_year" type="number" min="1900" max="2100" value="{{ old('hs_grad_year', $person->effectiveHsGradYear()) }}" class="crm-input" :disabled="!isRecruitingStatus()">
                        <x-input-error :messages="$errors->get('hs_grad_year')" class="mt-2" />
                    </div>

                    <div>
                        @php
                            $selectedInterestLevel = old('interest_level', $person->recruitingProfile && $person->effectiveRecruitingEngagementStage() === null ? '' : ($person->effectiveInterestLevel() ?? App\Models\Person::DEFAULT_INTEREST_LEVEL));
                        @endphp
                        <x-input-label for="interest_level" :value="'Interest Level'" />
                        <select id="interest_level" name="interest_level" class="crm-select" :disabled="!isRecruitingStatus()">
                            @if ($person->recruitingProfile && $person->effectiveRecruitingEngagementStage() === null)
                                <option value="" @selected($selectedInterestLevel === '')>No Stage</option>
                            @endif
                            @foreach ($interestLevels as $level)
                                <option value="{{ $level }}" @selected($selectedInterestLevel === $level)>{{ $level }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('interest_level')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="origin" :value="'Origin'" />
                        <select id="origin" name="origin" class="crm-select" :disabled="!isRecruitingStatus()">
                            <option value="">No origin selected</option>
                            @foreach (App\Models\Person::ORIGINS as $origin)
                                <option value="{{ $origin }}" @selected(old('origin', $person->effectiveOrigin()) === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('origin')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="recruiter_id" :value="'Recruiter'" />
                        <select id="recruiter_id" name="recruiter_id" class="crm-select" :disabled="!isRecruitingStatus()">
                            <option value="">Unassigned</option>
                            @foreach ($recruiterOptions as $recruiter)
                                <option value="{{ $recruiter->id }}" @selected((string) old('recruiter_id', $person->effectiveRecruiterId()) === (string) $recruiter->id)>{{ $recruiter->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('recruiter_id')" class="mt-2" />
                    </div>

                    <div class="md:col-span-2 xl:col-span-4">
                        <x-input-label for="majors_of_interest" :value="'Majors of interest'" />
                        <div class="mt-2 grid gap-3 rounded-2xl border border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach (App\Models\Person::MAJORS_OF_INTEREST as $major)
                                <label class="flex items-start gap-3 text-sm text-slate-700">
                                    <input type="checkbox" name="majors_of_interest[]" value="{{ $major }}" class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(in_array($major, $selectedMajors, true)) :disabled="!isRecruitingStatus()">
                                    <span>{{ $major }}</span>
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('majors_of_interest')" class="mt-2" />
                        <x-input-error :messages="$errors->get('majors_of_interest.*')" class="mt-2" />
                    </div>
                </div>
            </template>
            @endif

            @if ($canEditAcademicProfile)
            <template x-if="isAttendeeStatus()">
                <div class="contents">
                    <div>
                        <x-input-label for="completion_status" :value="'Completion status'" />
                        <select id="completion_status" name="completion_status" class="crm-select" :disabled="!isAttendeeStatus()">
                            <option value="">No completion status</option>
                            @foreach ($completionStatuses as $status)
                                <option value="{{ $status }}" @selected(old('completion_status', $person->effectiveCompletionStatus()) === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('completion_status')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="pbc_grad_year" :value="'PBC grad year'" />
                        <input id="pbc_grad_year" name="pbc_grad_year" type="number" min="1900" max="2100" value="{{ old('pbc_grad_year', $person->effectivePbcGradYear()) }}" class="crm-input" :disabled="!isAttendeeStatus()">
                        <x-input-error :messages="$errors->get('pbc_grad_year')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="major_studied" :value="'Major studied'" />
                        <select id="major_studied" name="major_studied" class="crm-select" :disabled="!isAttendeeStatus()">
                            <option value="">Select major studied</option>
                            @foreach (App\Models\Person::MAJORS_OF_INTEREST as $major)
                                <option value="{{ $major }}" @selected(old('major_studied', $person->effectiveMajorStudied()) === $major)>{{ $major }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('major_studied')" class="mt-2" />
                    </div>
                </div>
            </template>
            @endif
        </div>
    </section>
    @endif

    @if ($canEditGuestSpeakerProfile && ($profileContext ?? null) === 'guest_speaker')
    <section class="space-y-6 rounded-3xl border border-slate-200 px-6 py-6">
        <div>
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Guest Speaker Profile</p>
            <p class="mt-2 text-sm text-slate-600">Speaker preferences and bio details are saved with the new guest speaker profile.</p>
        </div>

        <div class="grid gap-6 md:grid-cols-2">
            <div>
                <x-input-label for="shirt_size" :value="'Shirt size'" />
                <input id="shirt_size" name="shirt_size" type="text" value="{{ old('shirt_size') }}" class="crm-input">
                <x-input-error :messages="$errors->get('shirt_size')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="headshot_path" :value="'Headshot path or URL'" />
                <input id="headshot_path" name="headshot_path" type="text" value="{{ old('headshot_path') }}" class="crm-input">
                <x-input-error :messages="$errors->get('headshot_path')" class="mt-2" />
            </div>

            <div class="md:col-span-2">
                <x-input-label for="snack_preferences" :value="'Snack preferences'" />
                <textarea id="snack_preferences" name="snack_preferences" class="mt-1 min-h-20 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500">{{ old('snack_preferences') }}</textarea>
                <x-input-error :messages="$errors->get('snack_preferences')" class="mt-2" />
            </div>

            <div class="md:col-span-2">
                <x-input-label for="bio" :value="'Bio'" />
                <textarea id="bio" name="bio" class="mt-1 min-h-28 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500">{{ old('bio') }}</textarea>
                <x-input-error :messages="$errors->get('bio')" class="mt-2" />
            </div>
        </div>
    </section>
    @endif

    <div class="flex items-center gap-3">
        <button type="submit" class="crm-button-primary">{{ $submitLabel }}</button>
        @if ($cancelDrawerClose ?? false)
            <button type="button" onclick="window.crmDrawers?.closeRecordDrawer()" class="crm-button-secondary">Cancel</button>
        @elseif (isset($cancelDrawerRoute))
            <button type="button" hx-get="{{ $cancelDrawerRoute }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary">Cancel</button>
        @else
            <a href="{{ $cancelRoute }}" class="crm-button-secondary">Cancel</a>
        @endif
    </div>
</div>
