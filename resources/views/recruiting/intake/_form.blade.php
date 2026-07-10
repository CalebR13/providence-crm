@csrf

@php
    $formId ??= 'recruit-intake-form';
    $drawer = (bool) ($drawer ?? false);
    $duplicateTargetId = $formId.'-duplicate-candidates';
    $selectedMajors = collect(old('majors_of_interest', []))->filter()->values()->all();
    $selectedInterestLevel = old('interest_level', $defaultInterestLevel);
    $selectedRecruiterId = old('recruiter_id', $defaultRecruiterId);
    $selectedChurchId = (string) old('home_church_id', '');
    $existingPersonId = (string) old('existing_person_id', '');
    $stateGridClass = 'grid grid-cols-[minmax(0,1fr)_5rem_7rem] gap-3';
@endphp

<div
    x-data="{
        selectedChurchId: @js($selectedChurchId),
        existingPersonId: @js($existingPersonId),
        existingPersonName: '',
        useExistingRecruit(id, name) {
            this.existingPersonId = String(id);
            this.existingPersonName = name;
            this.$nextTick(() => document.getElementById(@js($formId.'-selected-person'))?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },
        clearExistingRecruit() {
            this.existingPersonId = '';
            this.existingPersonName = '';
        },
    }"
    @search-select-selected="if ($event.detail.name === 'home_church_id') selectedChurchId = String($event.detail.value ?? '')"
    class="space-y-4 p-4 sm:p-6"
>
    <input id="{{ $formId }}-existing_person_id" type="hidden" name="existing_person_id" x-model="existingPersonId">

    <section class="rounded-3xl border border-cyan-100 bg-gradient-to-br from-cyan-50 via-white to-sky-50 p-4 sm:p-5">
        <div class="flex items-start gap-3">
            <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-cyan-600 text-white shadow-sm shadow-cyan-950/10">
                <x-lucide-clipboard-pen-line class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="text-sm font-semibold uppercase tracking-[0.18em] text-cyan-700">Interest Card</p>
                <h4 class="mt-1 text-xl font-semibold text-slate-950">Enter the recruit from the card</h4>
                <p class="mt-1 text-sm leading-6 text-slate-600">As details are entered, possible existing people will appear below. Phone and email are only context because families often share them.</p>
            </div>
        </div>
    </section>

    <section id="{{ $formId }}-selected-person" x-show="existingPersonId !== ''" x-transition class="rounded-2xl border border-amber-200 bg-amber-50 p-4" style="display: none;">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-amber-700">Existing Person Selected</p>
                <p class="mt-1 text-sm font-medium text-amber-950">This card will be added to <span x-text="existingPersonName || 'the selected person'"></span>. Blank fields may be filled in, but existing contact/church values will not be overwritten.</p>
            </div>
            <button type="button" class="text-sm font-semibold text-amber-800 hover:text-amber-950" @click="clearExistingRecruit()">Clear</button>
        </div>
    </section>

    <section class="grid gap-4 rounded-3xl border border-slate-200 p-4 sm:p-5">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Student</p>
            <p class="mt-1 text-sm text-slate-500">Name, demographics, and school year.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="{{ $formId }}-first_name" :value="'First name'" />
                <input id="{{ $formId }}-first_name" name="first_name" type="text" value="{{ old('first_name') }}" class="crm-input text-base" autocomplete="given-name" required>
                <x-input-error :messages="$errors->get('first_name')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="{{ $formId }}-last_name" :value="'Last name'" />
                <input id="{{ $formId }}-last_name" name="last_name" type="text" value="{{ old('last_name') }}" class="crm-input text-base" autocomplete="family-name" required>
                <x-input-error :messages="$errors->get('last_name')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="{{ $formId }}-gender" :value="'Gender'" />
                <select id="{{ $formId }}-gender" name="gender" class="crm-select text-base">
                    <option value="">Select gender</option>
                    @foreach ($genders as $gender)
                        <option value="{{ $gender }}" @selected(old('gender') === $gender)>{{ str($gender)->title() }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('gender')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="{{ $formId }}-birthday" :value="'Date of birth'" />
                <input id="{{ $formId }}-birthday" name="birthday" type="date" value="{{ old('birthday') }}" class="crm-input text-base">
                <x-input-error :messages="$errors->get('birthday')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="{{ $formId }}-hs_grad_year" :value="'HS Grad Year'" />
                <input id="{{ $formId }}-hs_grad_year" name="hs_grad_year" type="number" min="1900" max="2100" inputmode="numeric" value="{{ old('hs_grad_year') }}" class="crm-input text-base" placeholder="2027">
                <x-input-error :messages="$errors->get('hs_grad_year')" class="mt-2" />
            </div>
        </div>
    </section>

    <section class="grid gap-4 rounded-3xl border border-slate-200 p-4 sm:p-5">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Duplicate Check</p>
            <p class="mt-1 text-sm text-slate-500">Select a match if this card belongs to someone already in the system.</p>
        </div>
        <div
            id="{{ $duplicateTargetId }}"
            hx-get="{{ route('recruiting.intake.duplicate-candidates') }}"
            hx-trigger="load, input delay:500ms from:#{{ $formId }}, change delay:300ms from:#{{ $formId }}, search-select-selected from:#{{ $formId }}"
            hx-include="#{{ $formId }}"
            hx-sync="#{{ $duplicateTargetId }}:replace"
            hx-swap="innerHTML"
        >
            @include('recruiting.intake._duplicate-candidates', ['candidates' => collect(), 'searched' => false, 'selectedPersonId' => null])
        </div>
    </section>

    <section class="grid gap-4 rounded-3xl border border-slate-200 p-4 sm:p-5">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Contact</p>
            <p class="mt-1 text-sm text-slate-500">Shared family contact info is okay, but it will not force duplicate matching.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="{{ $formId }}-email" :value="'Email'" />
                <input id="{{ $formId }}-email" name="email" type="email" value="{{ old('email') }}" class="crm-input text-base" autocomplete="email" placeholder="student@example.com">
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>
            <div>
                <x-phone-input name="phone" id="{{ $formId }}-phone" :value="old('phone')" />
                <x-input-error :messages="$errors->get('phone')" class="mt-2" />
            </div>
            <div class="sm:col-span-2">
                <x-input-label for="{{ $formId }}-address_street" :value="'Street address'" />
                <input id="{{ $formId }}-address_street" name="address_street" type="text" value="{{ old('address_street') }}" class="crm-input text-base" autocomplete="street-address" placeholder="123 Main St">
                <x-input-error :messages="$errors->get('address_street')" class="mt-2" />
            </div>
            <div class="sm:col-span-2 {{ $stateGridClass }}">
                <div>
                    <x-input-label for="{{ $formId }}-address_city" :value="'City'" />
                    <input id="{{ $formId }}-address_city" name="address_city" type="text" value="{{ old('address_city') }}" class="crm-input text-base" autocomplete="address-level2">
                </div>
                <div>
                    <x-input-label for="{{ $formId }}-address_state" :value="'State'" />
                    <input id="{{ $formId }}-address_state" name="address_state" type="text" maxlength="2" value="{{ old('address_state') }}" class="crm-input text-base uppercase" autocomplete="address-level1">
                </div>
                <div>
                    <x-input-label for="{{ $formId }}-address_zip" :value="'Zip'" />
                    <input id="{{ $formId }}-address_zip" name="address_zip" type="text" value="{{ old('address_zip') }}" class="crm-input text-base" autocomplete="postal-code">
                </div>
            </div>
        </div>
        <x-input-error :messages="$errors->get('address_city')" class="mt-1" />
        <x-input-error :messages="$errors->get('address_state')" class="mt-1" />
        <x-input-error :messages="$errors->get('address_zip')" class="mt-1" />
    </section>

    <section class="grid gap-4 rounded-3xl border border-slate-200 p-4 sm:p-5">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Church</p>
            <p class="mt-1 text-sm text-slate-500">Search first. If the church exists, no pastor or address entry is needed.</p>
        </div>

        <x-church-search-select
            name="home_church_id"
            label="Find church"
            :selected="old('home_church_id')"
            empty-option="No church selected"
            :search-on-focus="false"
        />

        <div x-show="selectedChurchId === ''" x-transition class="grid gap-4 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-4">
            <div>
                <p class="text-sm font-semibold text-slate-800">Church not found?</p>
                <p class="mt-1 text-xs text-slate-500">Enter what is on the card. Keep it minimal if details are unknown.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-input-label for="{{ $formId }}-church_name" :value="'Church name'" />
                    <input id="{{ $formId }}-church_name" name="church_name" type="text" value="{{ old('church_name') }}" class="crm-input text-base" placeholder="Grace Baptist Church">
                    <x-input-error :messages="$errors->get('church_name')" class="mt-2" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="{{ $formId }}-church_pastor" :value="'Pastor name'" />
                    <input id="{{ $formId }}-church_pastor" name="church_pastor" type="text" value="{{ old('church_pastor') }}" class="crm-input text-base" placeholder="Pastor's full name">
                    <x-input-error :messages="$errors->get('church_pastor')" class="mt-2" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="{{ $formId }}-church_address_street" :value="'Church street'" />
                    <input id="{{ $formId }}-church_address_street" name="church_address_street" type="text" value="{{ old('church_address_street') }}" class="crm-input text-base">
                    <x-input-error :messages="$errors->get('church_address_street')" class="mt-2" />
                </div>
                <div class="sm:col-span-2 {{ $stateGridClass }}">
                    <div>
                        <x-input-label for="{{ $formId }}-church_address_city" :value="'Church city'" />
                        <input id="{{ $formId }}-church_address_city" name="church_address_city" type="text" value="{{ old('church_address_city') }}" class="crm-input text-base">
                    </div>
                    <div>
                        <x-input-label for="{{ $formId }}-church_address_state" :value="'State'" />
                        <input id="{{ $formId }}-church_address_state" name="church_address_state" type="text" maxlength="2" value="{{ old('church_address_state') }}" class="crm-input text-base uppercase">
                    </div>
                    <div>
                        <x-input-label for="{{ $formId }}-church_address_zip" :value="'Zip'" />
                        <input id="{{ $formId }}-church_address_zip" name="church_address_zip" type="text" value="{{ old('church_address_zip') }}" class="crm-input text-base">
                    </div>
                </div>
            </div>
            <x-input-error :messages="$errors->get('church_address_city')" class="mt-1" />
            <x-input-error :messages="$errors->get('church_address_state')" class="mt-1" />
            <x-input-error :messages="$errors->get('church_address_zip')" class="mt-1" />
        </div>
    </section>

    <section class="grid gap-4 rounded-3xl border border-slate-200 p-4 sm:p-5">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Recruiting Profile</p>
            <p class="mt-1 text-sm text-slate-500">A recruiting profile is created automatically. Stage defaults to Aware.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="{{ $formId }}-interest_level" :value="'Stage'" />
                <select id="{{ $formId }}-interest_level" name="interest_level" class="crm-select text-base" required>
                    @foreach ($interestLevels as $level)
                        <option value="{{ $level }}" @selected($selectedInterestLevel === $level)>{{ $level }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('interest_level')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="{{ $formId }}-origin" :value="'Origin'" />
                <select id="{{ $formId }}-origin" name="origin" class="crm-select text-base">
                    <option value="">No origin selected</option>
                    @foreach ($origins as $origin)
                        <option value="{{ $origin }}" @selected(old('origin') === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('origin')" class="mt-2" />
            </div>
            <div class="sm:col-span-2">
                <x-input-label for="{{ $formId }}-recruiter_id" :value="'Recruiter'" />
                <select id="{{ $formId }}-recruiter_id" name="recruiter_id" class="crm-select text-base">
                    <option value="">Unassigned</option>
                    @foreach ($recruiterOptions as $recruiter)
                        <option value="{{ $recruiter->id }}" @selected((string) $selectedRecruiterId === (string) $recruiter->id)>{{ $recruiter->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('recruiter_id')" class="mt-2" />
            </div>
        </div>

        <div class="grid gap-3">
            <p class="text-sm font-semibold text-slate-800">Interests</p>
            <label class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-white p-3 text-sm font-medium text-slate-700 shadow-sm">
                <input type="checkbox" name="visit_interest" value="1" class="mt-1 rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('visit_interest'))>
                <span>Interested in visiting campus</span>
            </label>
            <label class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-white p-3 text-sm font-medium text-slate-700 shadow-sm">
                <input type="checkbox" name="application_interest" value="1" class="mt-1 rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('application_interest'))>
                <span>Interested in applying to Providence</span>
            </label>
        </div>

        <div>
            <p class="mb-2 text-sm font-semibold text-slate-800">Majors of Interest</p>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($majors as $major)
                    <label class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-white p-3 text-sm text-slate-700">
                        <input type="checkbox" name="majors_of_interest[]" value="{{ $major }}" class="mt-1 rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(in_array($major, $selectedMajors, true))>
                        <span>{{ $major }}</span>
                    </label>
                @endforeach
            </div>
            <x-input-error :messages="$errors->get('majors_of_interest')" class="mt-2" />
            <x-input-error :messages="$errors->get('majors_of_interest.*')" class="mt-2" />
        </div>
    </section>

    <section class="grid gap-4 rounded-3xl border border-slate-200 p-4 sm:p-5">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Notes</p>
            <p class="mt-1 text-sm text-slate-500">Optional card notes or context for staff follow-up.</p>
        </div>
        <textarea name="notes" rows="4" class="crm-input text-base" placeholder="Anything else written on the card?">{{ old('notes') }}</textarea>
        <x-input-error :messages="$errors->get('notes')" class="mt-2" />
    </section>

    <div class="sticky bottom-0 z-10 -mx-4 -mb-4 border-t border-slate-200 bg-white/95 p-4 shadow-[0_-16px_32px_rgba(15,23,42,0.08)] backdrop-blur sm:-mx-6 sm:-mb-6 sm:px-6">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-xs leading-5 text-slate-500">Photo upload is intentionally deferred. Save the recruit now and add documents later if needed.</p>
            <div class="flex flex-col gap-2 sm:flex-row">
                @if ($drawer)
                    <button type="button" onclick="window.crmDrawers?.closeRecordDrawer()" class="crm-button-secondary justify-center">Cancel</button>
                    <button type="submit" name="after_submit" value="show" class="crm-button-primary justify-center">Save Recruit</button>
                @else
                    <button type="submit" name="after_submit" value="another" class="crm-button-secondary justify-center">Save & Add Another</button>
                    <button type="submit" name="after_submit" value="show" class="crm-button-primary justify-center">Save Recruit</button>
                @endif
            </div>
        </div>
    </div>
</div>
