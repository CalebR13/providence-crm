<div id="person-drawer-modal">
    @php
        $profileLabels = [
            'recruiting' => 'Recruiting Profile',
            'academic' => 'Academic Profile',
            'ministry' => 'Ministry Profile',
            'guest_speaker' => 'Guest Speaker Profile',
        ];
        $profileLabel = $profileLabels[$profile] ?? str($profile)->replace('_', ' ')->title();
    @endphp

    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/45 p-3 sm:p-4" onclick="if (event.target === this) document.getElementById('person-drawer-modal')?.replaceChildren()">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Create {{ $profileLabel }}</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $person->full_name }}</h3>
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" aria-label="Close profile form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form method="POST" action="{{ route('people.profile.profiles.store', [$person, $profile]) }}" hx-post="{{ route('people.profile.profiles.store', [$person, $profile]) }}" hx-target="#person-profile-cards" hx-swap="outerHTML" class="space-y-4 p-5">
                @csrf

                @switch($profile)
                    @case('recruiting')
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <x-input-label value="Stage" />
                                <select name="engagement_stage" class="crm-select mt-1" required autofocus>
                                    @foreach (App\Models\Person::RECRUITING_ENGAGEMENT_STAGES as $stageLabel => $stageValue)
                                        <option value="{{ $stageValue }}" @selected(old('engagement_stage', App\Models\Person::DEFAULT_RECRUITING_ENGAGEMENT_STAGE) === $stageValue)>{{ $stageLabel }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('engagement_stage')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label value="Recruiter" />
                                <select name="recruiter_id" class="crm-select mt-1">
                                    <option value="">Unassigned</option>
                                    @foreach ($recruiterOptions as $recruiter)
                                        <option value="{{ $recruiter->id }}" @selected((string) old('recruiter_id') === (string) $recruiter->id)>{{ $recruiter->name }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('recruiter_id')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label value="HS grad year" />
                                <input name="hs_grad_year" type="number" min="1900" max="2100" value="{{ old('hs_grad_year') }}" class="crm-input mt-1" placeholder="No grad year">
                                <x-input-error :messages="$errors->get('hs_grad_year')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label value="Origin" />
                                <select name="origin" class="crm-select mt-1">
                                    <option value="">No origin selected</option>
                                    @foreach (App\Models\Person::ORIGINS as $origin)
                                        <option value="{{ $origin }}" @selected(old('origin') === $origin)>{{ str($origin)->replace('_', ' ')->title() }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('origin')" class="mt-2" />
                            </div>
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-slate-700">Majors of interest</p>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                @foreach (App\Models\Person::MAJORS_OF_INTEREST as $major)
                                    <label class="flex items-start gap-2 rounded-lg border border-slate-200 px-2.5 py-2 text-xs font-medium text-slate-700">
                                        <input type="checkbox" name="majors_of_interest[]" value="{{ $major }}" class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(in_array($major, old('majors_of_interest', []), true))>
                                        <span>{{ $major }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('majors_of_interest')" class="mt-2" />
                        </div>
                        @break

                    @case('academic')
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <x-input-label value="Student status" />
                                <select name="student_status" class="crm-select mt-1" required autofocus>
                                    @foreach (['application_submitted' => 'Onboarding', 'current_student' => 'Current student', 'alumni' => 'Alumni', 'former_student' => 'Former student'] as $value => $statusLabel)
                                        <option value="{{ $value }}" @selected(old('student_status', 'application_submitted') === $value)>{{ $statusLabel }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('student_status')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label value="PBC grad year" />
                                <input name="pbc_grad_year" type="number" min="1900" max="2100" value="{{ old('pbc_grad_year') }}" class="crm-input mt-1" placeholder="No PBC grad year">
                            </div>
                            <div>
                                <x-input-label value="Major studied" />
                                <select name="major_studied" class="crm-select mt-1">
                                    <option value="">No major selected</option>
                                    @foreach (App\Models\Person::MAJORS_OF_INTEREST as $major)
                                        <option value="{{ $major }}" @selected(old('major_studied') === $major)>{{ $major }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label value="Completion status" />
                                <select name="completion_status" class="crm-select mt-1">
                                    <option value="">No completion status</option>
                                    @foreach (App\Models\Person::COMPLETION_STATUSES as $status)
                                        <option value="{{ $status }}" @selected(old('completion_status') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        @break

                    @case('ministry')
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <x-input-label value="Ministry role" />
                                <select name="ministry_role" class="crm-select mt-1" required autofocus>
                                    @foreach (App\Models\Person::MINISTRY_ROLE_OPTIONS as $value => $roleLabel)
                                        @if ($value !== 'member')
                                            <option value="{{ $value }}" @selected(old('ministry_role') === $value)>{{ $roleLabel }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('ministry_role')" class="mt-2" />
                            </div>
                            <div>
                                <x-church-search-select name="home_church_id" label="Primary church" :selected="old('home_church_id', $person->home_church_id)" empty-option="Unknown / No Church" :search-on-focus="false" />
                            </div>
                        </div>
                        @include('people.profile._history-fields')
                        @break

                    @case('guest_speaker')
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><x-input-label value="Shirt size" /><input name="shirt_size" type="text" value="{{ old('shirt_size') }}" class="crm-input mt-1" autofocus></div>
                            <div><x-input-label value="Headshot path or URL" /><input name="headshot_path" type="text" value="{{ old('headshot_path') }}" class="crm-input mt-1"></div>
                            <div class="sm:col-span-2"><x-input-label value="Snack preferences" /><textarea name="snack_preferences" class="mt-1 min-h-20 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500">{{ old('snack_preferences') }}</textarea></div>
                            <div class="sm:col-span-2"><x-input-label value="Bio" /><textarea name="bio" class="mt-1 min-h-28 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500">{{ old('bio') }}</textarea></div>
                        </div>
                        @break
                @endswitch

                <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" class="crm-button-secondary">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2"><x-lucide-plus class="h-4 w-4" />Create profile</button>
                </div>
            </form>
        </div>
    </div>
</div>
