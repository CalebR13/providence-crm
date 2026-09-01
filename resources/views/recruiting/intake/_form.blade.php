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

    $selectedChurch = $selectedChurchId !== ''
        ? App\Models\Church::query()->select(['id', 'name', 'senior_pastor_id', 'pastor', 'address_city', 'address_state'])->with('seniorPastor:id,first_name,last_name')->find($selectedChurchId)
        : null;

    $selectedExistingPerson = $existingPersonId !== ''
        ? App\Models\Person::query()
            ->select(['id', 'first_name', 'last_name', 'birthday', 'home_church_id'])
            ->with(['homeChurch:id,name,pastor,address_city,address_state', 'recruitingProfile:id,person_id,hs_grad_year,engagement_stage,inactive_at'])
            ->find($existingPersonId)
        : null;

    $existingPersonDetails = $selectedExistingPerson
        ? collect([
            $selectedExistingPerson->birthday ? $selectedExistingPerson->birthday->format('M j, Y') : null,
            $selectedExistingPerson->effectiveHsGradYear() ? 'HS '.$selectedExistingPerson->effectiveHsGradYear() : null,
            $selectedExistingPerson->homeChurch?->display_name,
        ])->filter()->join(' · ')
        : '';

    $churchFields = ['home_church_id', 'church_name', 'church_pastor', 'church_senior_pastor_id', 'church_address_street', 'church_address_city', 'church_address_state', 'church_address_zip'];
    $personFields = ['first_name', 'last_name', 'gender', 'birthday', 'hs_grad_year'];
    $hasChurchErrors = collect($churchFields)->contains(fn (string $field) => $errors->has($field));
    $hasPersonErrors = collect($personFields)->contains(fn (string $field) => $errors->has($field));
    $manualChurchHasInput = collect($churchFields)
        ->reject(fn (string $field) => $field === 'home_church_id')
        ->contains(fn (string $field) => filled(old($field)));
    $manualChurchOpen = blank($selectedChurchId) && ($manualChurchHasInput || $hasChurchErrors);
    $initialStep = match (true) {
        $hasChurchErrors => 'church',
        $hasPersonErrors => 'person',
        $errors->any() => 'details',
        session('recruit_intake_continue') && $selectedChurch => 'person',
        default => 'church',
    };
@endphp

<div
    x-data="{
        step: @js($initialStep),
        selectedChurchId: @js($selectedChurchId),
        selectedChurchLabel: @js($selectedChurch?->display_name ?? ''),
        manualChurchOpen: @js($manualChurchOpen),
        existingPersonId: @js($existingPersonId),
        existingPersonName: @js($selectedExistingPerson?->full_name ?? ''),
        existingPersonChurch: @js($selectedExistingPerson?->homeChurch?->display_name ?? ''),
        existingPersonDetails: @js($existingPersonDetails),
        existingPersonHasRecruitingProfile: @js((bool) $selectedExistingPerson?->recruitingProfile),
        pendingExistingRecruit: null,
        churchConflictOpen: false,
        churchConflict: { currentLabel: '', personLabel: '' },
        selectChurch(id, label) {
            const nextId = String(id ?? '');
            const changed = this.selectedChurchId !== nextId;
            this.selectedChurchId = nextId;
            this.selectedChurchLabel = label ?? '';
            this.manualChurchOpen = false;

            if (changed) this.clearExistingRecruit();
        },
        openManualChurch() {
            this.selectedChurchId = '';
            this.selectedChurchLabel = '';
            this.manualChurchOpen = true;
            this.clearExistingRecruit();
            this.$nextTick(() => document.getElementById(@js($formId.'-church_name'))?.focus());
        },
        continueToPerson() {
            if (this.manualChurchOpen && this.selectedChurchId === '') {
                const required = [
                    document.getElementById(@js($formId.'-church_name')),
                    document.getElementById(@js($formId.'-church_address_city')),
                    document.getElementById(@js($formId.'-church_address_state')),
                ];
                const invalid = required.find((field) => ! field?.value.trim());

                if (invalid) {
                    invalid.reportValidity();
                    invalid.focus();
                    return;
                }
            }

            this.step = 'person';
            this.$nextTick(() => document.getElementById(@js($formId.'-first_name'))?.focus());
        },
        continueToDetails() {
            const first = document.getElementById(@js($formId.'-first_name'));
            const last = document.getElementById(@js($formId.'-last_name'));

            if (! first?.value.trim() || ! last?.value.trim()) {
                this.step = 'person';
                this.$nextTick(() => (first?.value.trim() ? last : first)?.focus());
                return;
            }

            this.step = 'details';
            this.$nextTick(() => document.getElementById(@js($formId.'-email'))?.focus());
        },
        useExistingRecruit(person) {
            const personChurchId = String(person?.home_church_id ?? '');
            const selectedChurchId = String(this.selectedChurchId ?? '');
            const hasCurrentChurch = selectedChurchId !== '' || this.manualChurchOpen;
            const conflictsWithSelectedChurch = selectedChurchId !== '' && personChurchId !== '' && selectedChurchId !== personChurchId;
            const conflictsWithManualChurch = this.manualChurchOpen && personChurchId !== '';

            if (hasCurrentChurch && (conflictsWithSelectedChurch || conflictsWithManualChurch)) {
                this.pendingExistingRecruit = person;
                this.churchConflict = {
                    currentLabel: this.currentChurchLabel(),
                    personLabel: person.home_church_label || 'No church on record',
                };
                this.churchConflictOpen = true;
                return;
            }

            if (! hasCurrentChurch && personChurchId !== '') {
                this.setChurchSelection(personChurchId, person.home_church_label || person.church || '');
            }

            this.applyExistingRecruit(person);
        },
        applyExistingRecruit(person) {
            this.existingPersonId = String(person.id);
            this.existingPersonName = person.name ?? '';
            this.existingPersonChurch = person.church ?? '';
            this.existingPersonDetails = person.details ?? '';
            this.existingPersonHasRecruitingProfile = Boolean(person.has_recruiting_profile);
            this.prefillExistingRecruit(person);
            this.$nextTick(() => document.getElementById(@js($formId.'-selected-person'))?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },
        useCurrentChurchForPending() {
            if (! this.pendingExistingRecruit) return;

            this.applyExistingRecruit(this.pendingExistingRecruit);
            this.pendingExistingRecruit = null;
            this.churchConflictOpen = false;
        },
        usePersonChurchForPending() {
            if (! this.pendingExistingRecruit) return;

            const person = this.pendingExistingRecruit;
            this.setChurchSelection(person.home_church_id, person.home_church_label || person.church || '');
            this.applyExistingRecruit(person);
            this.pendingExistingRecruit = null;
            this.churchConflictOpen = false;
        },
        clearExistingRecruit() {
            this.existingPersonId = '';
            this.existingPersonName = '';
            this.existingPersonChurch = '';
            this.existingPersonDetails = '';
            this.existingPersonHasRecruitingProfile = false;
        },
        currentChurchLabel() {
            if (this.manualChurchOpen) {
                return document.getElementById(@js($formId.'-church_name'))?.value.trim() || 'New church from this card';
            }

            return this.selectedChurchLabel || 'No church selected';
        },
        setChurchSelection(id, label) {
            const field = this.$root.querySelector('input[name=home_church_id]');
            const value = String(id ?? '');
            const selectedLabel = label ?? '';

            this.selectedChurchId = value;
            this.selectedChurchLabel = selectedLabel;
            this.manualChurchOpen = false;

            if (field) {
                field.value = value;
                const component = field.closest('[x-data]');
                component?.dispatchEvent(new CustomEvent('search-select-selected', {
                    bubbles: true,
                    detail: { name: 'home_church_id', value, label: selectedLabel },
                }));
            }
        },
        setField(name, value, eventName = 'input') {
            if (value === null || value === undefined || value === '') return;

            const field = this.$root.querySelector(`[name='${name}']`);
            if (! field) return;

            field.value = value;
            field.dispatchEvent(new Event(eventName, { bubbles: true }));
        },
        setCheckbox(name, checked) {
            const field = this.$root.querySelector(`[name='${name}']`);
            if (! field) return;

            field.checked = Boolean(checked);
            field.dispatchEvent(new Event('change', { bubbles: true }));
        },
        setCheckboxGroup(name, values) {
            if (! Array.isArray(values)) return;

            const selectedValues = values.map(String);
            this.$root.querySelectorAll(`[name='${name}']`).forEach((field) => {
                field.checked = selectedValues.includes(String(field.value));
                field.dispatchEvent(new Event('change', { bubbles: true }));
            });
        },
        prefillExistingRecruit(person) {
            this.setField('first_name', person.first_name);
            this.setField('last_name', person.last_name);
            this.setField('gender', person.gender, 'change');
            this.setField('birthday', person.birthday);
            this.setField('email', person.email);
            this.setField('address_street', person.address_street);
            this.setField('address_city', person.address_city);
            this.setField('address_state', person.address_state);
            this.setField('address_zip', person.address_zip);

            if (person.phone) {
                window.dispatchEvent(new CustomEvent('phone-input-fill', {
                    detail: { id: @js($formId.'-phone'), value: person.phone, international: person.phone_international },
                }));
            }

            if (person.has_recruiting_profile) {
                this.setField('interest_level', person.interest_level, 'change');
                this.setField('hs_grad_year', person.hs_grad_year);
                this.setField('origin', person.origin, 'change');
                this.setField('recruiter_id', person.recruiter_id, 'change');
                this.setCheckbox('visit_interest', person.visit_interest);
                this.setCheckbox('application_interest', person.application_interest);
                this.setCheckboxGroup('majors_of_interest[]', person.majors_of_interest ?? []);
            } else {
                this.setField('hs_grad_year', person.hs_grad_year);
            }
        },
    }"
    @search-select-selected="if ($event.detail.name === 'home_church_id') selectChurch($event.detail.value, $event.detail.label)"
    @search-select-cleared="if ($event.detail.name === 'home_church_id') selectChurch('', '')"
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
                <h4 class="mt-1 text-xl font-semibold text-slate-950">New recruit</h4>
            </div>
        </div>
    </section>

    <nav class="grid gap-2 sm:grid-cols-3" aria-label="Recruit intake steps">
        <button type="button" @click="step = 'church'" :class="step === 'church' ? 'border-cyan-300 bg-cyan-50 text-cyan-800' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-800'" class="rounded-2xl border px-4 py-3 text-left text-sm font-semibold transition">
            <span class="block text-xs uppercase tracking-[0.16em]">Step 1</span>
            Church
        </button>
        <button type="button" @click="step = 'person'" :class="step === 'person' ? 'border-cyan-300 bg-cyan-50 text-cyan-800' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-800'" class="rounded-2xl border px-4 py-3 text-left text-sm font-semibold transition">
            <span class="block text-xs uppercase tracking-[0.16em]">Step 2</span>
            Person
        </button>
        <button type="button" @click="continueToDetails()" :class="step === 'details' ? 'border-cyan-300 bg-cyan-50 text-cyan-800' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-800'" class="rounded-2xl border px-4 py-3 text-left text-sm font-semibold transition">
            <span class="block text-xs uppercase tracking-[0.16em]">Step 3</span>
            Details
        </button>
    </nav>

    <div x-show="step !== 'church'" x-transition class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3" style="display: none;">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Church</p>
                <p class="mt-1 truncate text-sm font-semibold text-slate-950" x-text="selectedChurchLabel || (manualChurchOpen ? 'New church' : 'No church selected')"></p>
            </div>
            <button type="button" class="self-start rounded-lg px-3 py-1.5 text-xs font-semibold text-sky-700 transition hover:bg-white hover:text-sky-900 sm:self-auto" @click="step = 'church'">Change church</button>
        </div>
    </div>

    <section x-show="step === 'church'" x-transition class="grid gap-4 rounded-3xl border border-slate-200 p-4 sm:p-5">
        <div class="flex items-start gap-3">
            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-church class="h-5 w-5" /></span>
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Church</p>
                <p class="mt-1 text-sm text-slate-500">Pick the church tied to this card.</p>
            </div>
        </div>

        <x-church-search-select
            name="home_church_id"
            label="Find church"
            :selected="old('home_church_id')"
            empty-option="No church selected"
            :search-on-focus="false"
            :inline-results="true"
        />

        <x-person-search-select
            name="church_senior_pastor_id"
            label="Known senior pastor (optional)"
            :selected="old('church_senior_pastor_id')"
            empty-option="No senior pastor selected"
            context-church="home"
            min-chars="2"
            :show-selected-details="true"
        />

        <div x-show="selectedChurchId === '' && ! manualChurchOpen" x-transition class="flex flex-col gap-2 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between" style="display: none;">
            <p class="text-sm font-medium text-slate-600">No church selected.</p>
            <div class="flex flex-col gap-2 sm:flex-row">
                <button type="button" class="crm-button-secondary justify-center" @click="openManualChurch()">Add new church</button>
                <button type="button" class="crm-button-primary justify-center" @click="continueToPerson()">Continue</button>
            </div>
        </div>

        <div x-show="manualChurchOpen" x-transition class="grid gap-4 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-4" style="display: none;">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-input-label for="{{ $formId }}-church_name" :value="'Church name'" />
                    <input id="{{ $formId }}-church_name" name="church_name" type="text" value="{{ old('church_name') }}" class="crm-input text-base" placeholder="Grace Baptist Church" :disabled="! manualChurchOpen" :required="manualChurchOpen">
                    <x-input-error :messages="$errors->get('church_name')" class="mt-2" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="{{ $formId }}-church_pastor" :value="'Unlinked pastor name (review only)'" />
                    <input id="{{ $formId }}-church_pastor" name="church_pastor" type="text" value="{{ old('church_pastor') }}" class="crm-input text-base" placeholder="Pastor's full name" :disabled="! manualChurchOpen">
                    <x-input-error :messages="$errors->get('church_pastor')" class="mt-2" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="{{ $formId }}-church_address_street" :value="'Church street'" />
                    <input id="{{ $formId }}-church_address_street" name="church_address_street" type="text" value="{{ old('church_address_street') }}" class="crm-input text-base" :disabled="! manualChurchOpen">
                    <x-input-error :messages="$errors->get('church_address_street')" class="mt-2" />
                </div>
                <div class="sm:col-span-2 {{ $stateGridClass }}">
                    <div>
                        <x-input-label for="{{ $formId }}-church_address_city" :value="'Church city'" />
                        <input id="{{ $formId }}-church_address_city" name="church_address_city" type="text" value="{{ old('church_address_city') }}" class="crm-input text-base" :disabled="! manualChurchOpen" :required="manualChurchOpen">
                    </div>
                    <div>
                        <x-input-label for="{{ $formId }}-church_address_state" :value="'State'" />
                        <select id="{{ $formId }}-church_address_state" name="church_address_state" class="crm-select text-base" :disabled="! manualChurchOpen" :required="manualChurchOpen">
                            <option value="">State</option>
                            @foreach ($stateOptions as $code => $label)
                                <option value="{{ $code }}" @selected(old('church_address_state') === $code)>{{ $code }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="{{ $formId }}-church_address_zip" :value="'Zip'" />
                        <input id="{{ $formId }}-church_address_zip" name="church_address_zip" type="text" value="{{ old('church_address_zip') }}" class="crm-input text-base" :disabled="! manualChurchOpen">
                    </div>
                </div>
            </div>
            <x-input-error :messages="$errors->get('church_address_city')" class="mt-1" />
            <x-input-error :messages="$errors->get('church_address_state')" class="mt-1" />
            <x-input-error :messages="$errors->get('church_address_zip')" class="mt-1" />
        </div>

        <div x-show="selectedChurchId !== '' || manualChurchOpen" x-transition class="flex justify-end" style="display: none;">
            <button type="button" class="crm-button-primary justify-center" @click="continueToPerson()">Continue</button>
        </div>
    </section>

    <section x-show="step === 'person'" x-transition class="grid gap-4 rounded-3xl border border-slate-200 p-4 sm:p-5" style="display: none;">
        <div class="flex items-start gap-3">
            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-user-check class="h-5 w-5" /></span>
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Person</p>
                <p class="mt-1 text-sm text-slate-500">Find the student or continue with a new record.</p>
            </div>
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

        <section id="{{ $formId }}-selected-person" x-show="existingPersonId !== ''" x-transition class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4" style="display: none;">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">Using Existing Record</p>
                    <p class="mt-1 text-base font-semibold text-emerald-950" x-text="existingPersonName || 'Selected person'"></p>
                    <p x-show="existingPersonDetails !== ''" class="mt-1 text-sm text-emerald-800" x-text="existingPersonDetails"></p>
                    <p x-show="existingPersonChurch !== '' && existingPersonDetails === ''" class="mt-1 text-sm text-emerald-800" x-text="existingPersonChurch"></p>
                    <p x-show="existingPersonHasRecruitingProfile" class="mt-2 text-xs font-semibold uppercase tracking-[0.12em] text-emerald-700">Recruiting profile loaded</p>
                </div>
                <button type="button" class="shrink-0 text-sm font-semibold text-emerald-800 hover:text-emerald-950" @click="clearExistingRecruit()">Use new</button>
            </div>
        </section>

        <div x-show="existingPersonId === ''" x-transition class="grid gap-3" style="display: none;">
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
        </div>

        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <button type="button" class="crm-button-secondary justify-center" @click="step = 'church'">Back</button>
            <button type="button" class="crm-button-primary justify-center" @click="continueToDetails()" x-text="existingPersonId ? 'Continue with existing person' : 'Continue with new person'"></button>
        </div>
    </section>

    <section x-show="step === 'details'" x-transition class="space-y-4" style="display: none;">
        <section x-show="existingPersonId !== ''" x-transition class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4" style="display: none;">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">Existing Record</p>
                    <p class="mt-1 truncate text-sm font-semibold text-emerald-950" x-text="existingPersonName || 'Selected person'"></p>
                </div>
                <button type="button" class="self-start rounded-lg px-3 py-1.5 text-xs font-semibold text-emerald-800 transition hover:bg-white hover:text-emerald-950 sm:self-auto" @click="step = 'person'">Change person</button>
            </div>
        </section>

        <section class="grid gap-4 rounded-3xl border border-slate-200 p-4 sm:p-5">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Contact</p>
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
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-600">Recruiting Profile</p>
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
            </div>
            <textarea name="notes" rows="4" class="crm-input text-base" placeholder="Anything else written on the card?">{{ old('notes') }}</textarea>
            <x-input-error :messages="$errors->get('notes')" class="mt-2" />
        </section>

        <div class="sticky bottom-0 z-10 -mx-4 -mb-4 border-t border-slate-200 bg-white/95 p-4 shadow-[0_-16px_32px_rgba(15,23,42,0.08)] backdrop-blur sm:-mx-6 sm:-mb-6 sm:px-6">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <button type="button" class="crm-button-secondary justify-center" @click="step = 'person'">Back</button>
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
    </section>

    <template x-teleport="body">
    <div x-show="churchConflictOpen" x-transition class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 p-4" style="display: none;">
        <div class="w-full max-w-lg rounded-3xl border border-slate-200 bg-white p-5 shadow-2xl shadow-slate-950/20" @click.outside="churchConflictOpen = false">
            <div class="flex items-start gap-3">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-amber-50 text-amber-700 ring-1 ring-amber-100"><x-lucide-church class="h-5 w-5" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-amber-700">Church Conflict</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">Which church should this intake use?</h3>
                </div>
            </div>

            <div class="mt-5 grid gap-3">
                <button type="button" class="rounded-2xl border border-slate-200 bg-white p-4 text-left transition hover:border-cyan-300 hover:bg-cyan-50" @click="useCurrentChurchForPending()">
                    <span class="block text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Keep selected church</span>
                    <span class="mt-1 block text-sm font-semibold text-slate-950" x-text="churchConflict.currentLabel"></span>
                </button>
                <button type="button" class="rounded-2xl border border-slate-200 bg-white p-4 text-left transition hover:border-cyan-300 hover:bg-cyan-50" @click="usePersonChurchForPending()">
                    <span class="block text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Use person's church</span>
                    <span class="mt-1 block text-sm font-semibold text-slate-950" x-text="churchConflict.personLabel"></span>
                </button>
            </div>

            <div class="mt-4 flex justify-end">
                <button type="button" class="crm-button-secondary" @click="churchConflictOpen = false">Cancel</button>
            </div>
        </div>
    </div>
    </template>
</div>
