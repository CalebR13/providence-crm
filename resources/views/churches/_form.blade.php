@csrf

<div class="grid gap-6 md:grid-cols-2">
    <div>
        <x-input-label for="name" :value="'Church name'" />
        <input id="name" name="name" type="text" value="{{ old('name', $church->name) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div>
        <x-person-search-select
            name="senior_pastor_id"
            label="Senior pastor"
            :selected="old('senior_pastor_id', $church->senior_pastor_id)"
            empty-option="No linked senior pastor"
            context-church="home"
            min-chars="2"
            :show-selected-details="true"
        />
        <p class="mt-2 text-xs text-slate-500">Changing the senior pastor will also update the person's church and ministry history.</p>
    </div>

    <div class="md:col-span-2">
        <x-input-label for="address_street" :value="'Street'" />
        <input id="address_street" name="address_street" type="text" value="{{ old('address_street', $church->address_street) }}" class="crm-input">
        <x-input-error :messages="$errors->get('address_street')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="address_city" :value="'City'" />
        <input id="address_city" name="address_city" type="text" value="{{ old('address_city', $church->address_city) }}" class="crm-input">
        <x-input-error :messages="$errors->get('address_city')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="address_state" :value="'State'" />
        <input id="address_state" name="address_state" type="text" maxlength="2" value="{{ old('address_state', $church->address_state) }}" class="crm-input uppercase">
        <x-input-error :messages="$errors->get('address_state')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="address_zip" :value="'Zip'" />
        <input id="address_zip" name="address_zip" type="text" value="{{ old('address_zip', $church->address_zip) }}" class="crm-input">
        <x-input-error :messages="$errors->get('address_zip')" class="mt-2" />
    </div>

    <div>
        <x-phone-input name="phone" id="phone" :value="$church->phone" />
        <x-input-error :messages="$errors->get('phone')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="email" :value="'Email'" />
        <input id="email" name="email" type="email" value="{{ old('email', $church->email) }}" class="crm-input">
        <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="website" :value="'Website'" />
        <input id="website" name="website" type="text" inputmode="url" value="{{ old('website', $church->website) }}" class="crm-input" placeholder="example.org">
        <p class="mt-2 text-xs text-slate-500">https:// will be added automatically.</p>
        <x-input-error :messages="$errors->get('website')" class="mt-2" />
    </div>

    <div class="flex items-center pt-7">
        <label class="flex items-center gap-3 rounded-2xl border border-slate-200 px-4 py-3 text-sm font-medium text-slate-700">
            <input type="hidden" name="has_christian_school" value="0">
            <input id="has_christian_school" name="has_christian_school" type="checkbox" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('has_christian_school', $church->has_christian_school))>
            <span>Christian School</span>
        </label>
    </div>
</div>

@if ($church->exists)
    <input type="hidden" name="senior_pastor_transition_confirmed" :value="confirmed ? '1' : '0'">
    <input type="hidden" name="senior_pastor_selected_name" :value="selectedName">
    <input type="hidden" name="senior_pastor_current_church_name" :value="currentChurchName">
    <input type="hidden" name="senior_pastor_current_role_label" :value="currentRoleLabel">

    <template x-teleport="body">
    <div x-cloak x-show="transitionOpen" class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/45 p-3 sm:p-4" @keydown.escape.window="transitionOpen = false" @click.self="transitionOpen = false">
        <div role="dialog" aria-modal="true" aria-labelledby="senior-pastor-transition-title" class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                <div class="flex items-center gap-3">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-church class="h-5 w-5" /></span>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Confirm Transition</p>
                        <h3 id="senior-pastor-transition-title" class="mt-1 text-lg font-semibold text-slate-950">Assign <span x-text="selectedName"></span> as senior pastor</h3>
                    </div>
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" @click="transitionOpen = false" aria-label="Close transition dialog">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <div class="space-y-5 p-5">
                <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    <p class="font-semibold">This will update related history records.</p>
                    <p class="mt-1" x-show="currentChurchName">Their home church will move from <span class="font-semibold" x-text="currentChurchName"></span> to <span class="font-semibold">{{ $church->display_name }}</span>.</p>
                    <p class="mt-1" x-show="!currentChurchName">Their home church will be set to <span class="font-semibold">{{ $church->display_name }}</span>.</p>
                    @if ($church->seniorPastor)
                        <p class="mt-1">{{ $church->seniorPastor->full_name }}'s senior pastor tenure at this church will be ended.</p>
                    @endif
                </div>

                <div>
                    <x-input-label for="senior_pastor_ministry_role" :value="'Ministry role'" />
                    <p class="mt-1 text-xs text-slate-500">Current role: <span class="font-semibold" x-text="currentRoleLabel || 'No ministry role recorded'"></span></p>
                    <select id="senior_pastor_ministry_role" name="senior_pastor_ministry_role" form="{{ $formId }}" x-model="ministryRole" class="crm-select mt-2">
                        @foreach (App\Models\Person::MINISTRY_ROLE_OPTIONS as $value => $label)
                            <option value="{{ $value }}" @selected(old('senior_pastor_ministry_role', 'pastor') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('senior_pastor_ministry_role')" class="mt-2" />
                </div>

                @if ($church->seniorPastor)
                    <div>
                        <x-input-label for="previous_senior_pastor_ministry_role" :value="'New role for '.$church->seniorPastor->full_name" />
                        <p class="mt-1 text-xs text-slate-500">Defaults to Member. Their home church will remain {{ $church->display_name }}; change their church separately if they moved.</p>
                        <select id="previous_senior_pastor_ministry_role" name="previous_senior_pastor_ministry_role" form="{{ $formId }}" x-model="previousPastorMinistryRole" class="crm-select mt-2">
                            @foreach (App\Models\Person::MINISTRY_ROLE_OPTIONS as $value => $label)
                                <option value="{{ $value }}" @selected(old('previous_senior_pastor_ministry_role', 'member') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('previous_senior_pastor_ministry_role')" class="mt-2" />

                        <input type="hidden" name="previous_senior_pastor_changes_church" value="0" form="{{ $formId }}">
                        <label class="mt-3 flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" name="previous_senior_pastor_changes_church" value="1" form="{{ $formId }}" x-model="previousPastorChangesChurch" @change="previousPastorChurchError = false" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                            Also change {{ $church->seniorPastor->first_name }}'s home church
                        </label>

                        <div x-show="previousPastorChangesChurch" x-transition class="mt-3">
                            <x-church-search-select
                                name="previous_senior_pastor_home_church_id"
                                label="New home church"
                                :form="$formId"
                                :selected="old('previous_senior_pastor_home_church_id')"
                                empty-option="No church selected"
                                :search-on-focus="false"
                            />
                            <p x-show="previousPastorChurchError" class="mt-2 text-sm text-red-600">Select the previous pastor's new home church.</p>
                            <x-input-error :messages="$errors->get('previous_senior_pastor_home_church_id')" class="mt-2" />
                        </div>
                    </div>
                @endif

                <div>
                    <x-input-label for="senior_pastor_started_year" :value="'Became senior pastor'" />
                    <p class="mt-1 text-xs text-slate-500">Use as much date detail as is known. This date will start the new tenure and end the related previous tenures.</p>
                    <input type="hidden" name="senior_pastor_started_unknown" value="0" form="{{ $formId }}">
                    <label class="mt-2 flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="checkbox" name="senior_pastor_started_unknown" value="1" form="{{ $formId }}" x-model="dateUnknown" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        Date unknown
                    </label>
                    <div x-show="!dateUnknown" x-transition class="mt-2 grid grid-cols-3 gap-2">
                        <input id="senior_pastor_started_year" name="senior_pastor_started_year" form="{{ $formId }}" type="number" min="1800" max="2200" value="{{ old('senior_pastor_started_year') }}" placeholder="Year" class="crm-input-dense" x-ref="transitionYear" :disabled="dateUnknown">
                        <select name="senior_pastor_started_month" form="{{ $formId }}" class="crm-select-dense" :disabled="dateUnknown">
                            <option value="">Month</option>
                            @foreach (range(1, 12) as $month)
                                <option value="{{ $month }}" @selected((string) old('senior_pastor_started_month') === (string) $month)>{{ \Illuminate\Support\Carbon::create(null, $month)->format('M') }}</option>
                            @endforeach
                        </select>
                        <input name="senior_pastor_started_day" form="{{ $formId }}" type="number" min="1" max="31" value="{{ old('senior_pastor_started_day') }}" placeholder="Day" class="crm-input-dense" :disabled="dateUnknown">
                    </div>
                    <x-input-error :messages="$errors->get('senior_pastor_started_unknown')" class="mt-2" />
                    <x-input-error :messages="$errors->get('senior_pastor_started_year')" class="mt-2" />
                    <x-input-error :messages="$errors->get('senior_pastor_started_month')" class="mt-2" />
                    <x-input-error :messages="$errors->get('senior_pastor_started_day')" class="mt-2" />
                    <x-input-error :messages="$errors->get('senior_pastor_transition_confirmed')" class="mt-2" />
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" class="crm-button-secondary" @click="transitionOpen = false">Cancel</button>
                    <button type="button" class="crm-button-primary gap-2" @click="confirmTransition()"><x-lucide-check class="h-4 w-4" />Confirm transition</button>
                </div>
            </div>
        </div>
    </div>
    </template>
@endif

<div class="mt-8 flex items-center gap-3">
    <button type="submit" class="crm-button-primary">{{ $submitLabel }}</button>
    @if ($cancelDrawerClose ?? false)
        <button type="button" onclick="window.crmDrawers?.closeRecordDrawer()" class="crm-button-secondary">Cancel</button>
    @elseif (isset($cancelDrawerRoute))
        <button type="button" hx-get="{{ $cancelDrawerRoute }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary">Cancel</button>
    @else
        <a href="{{ $cancelRoute }}" class="crm-button-secondary">Cancel</a>
    @endif
</div>
