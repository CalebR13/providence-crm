@php
    $currentUser = auth()->user();
    $canViewRecruitingProfile = $currentUser?->canAccessSegment('recruiting');
    $canViewAcademicProfile = $currentUser?->canAccessSegment('academic');
    $canViewMinistryProfile = $currentUser?->canAccessSegment('ministry');
    $canViewGuestSpeakerProfile = $currentUser?->canAccessSegment('guest_speakers');
@endphp

<div id="person-profile-cards" class="grid gap-3 xl:grid-cols-2">
    @if ($canViewRecruitingProfile)
    <section class="rounded-2xl border border-cyan-200 bg-white p-4 shadow-sm shadow-cyan-950/5">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-target class="h-4 w-4" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-700">{{ $person->recruitingProfile ? 'Recruiting Profile' : 'Recruiting' }}</p>
                    <p class="text-xs text-slate-500">Stage, recruiter, origin, and interest.</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                @if ($person->hasActiveRecruitingProfile())
                    <span class="rounded-full bg-cyan-50 px-2.5 py-1 text-xs font-semibold text-cyan-700 ring-1 ring-cyan-100">Active</span>
                @elseif ($person->recruitingProfile)
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">Inactive</span>
                @endif
                <x-dropdown align="right" width="w-56" contentClasses="overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-xl shadow-slate-950/10">
                    <x-slot name="trigger"><button type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Recruiting profile actions"><x-lucide-ellipsis class="h-4 w-4" /></button></x-slot>
                    <x-slot name="content">
                        @if (! $person->recruitingProfile)
                            <button type="button" hx-get="{{ route('people.profile.profiles.modal.create', [$person, 'recruiting']) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="block w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">Create profile</button>
                        @elseif ($person->hasActiveRecruitingProfile())
                            <form method="POST" action="{{ route('people.drawer.recruiting.accept-application', $person) }}">@csrf<button type="submit" class="block w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">Accept application</button></form>
                            <details class="relative">
                                <summary class="block cursor-pointer rounded-lg px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Deactivate</summary>
                                <form method="POST" action="{{ route('people.drawer.recruiting.deactivate', $person) }}" class="space-y-2 px-3 pb-2">@csrf<select name="inactive_reason" class="crm-select-dense" required><option value="" disabled selected>Choose reason</option>@foreach (App\Models\RecruitingProfile::INACTIVE_REASONS as $reason => $reasonLabel)<option value="{{ $reason }}">{{ $reasonLabel }}</option>@endforeach</select><button type="submit" class="w-full rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-red-700">Deactivate recruit</button></form>
                            </details>
                        @else
                            <button type="button" hx-get="{{ route('people.profile.recruiting.modal.reactivate', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="block w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">Reactivate profile</button>
                        @endif
                    </x-slot>
                </x-dropdown>
            </div>
        </div>

        @if ($person->recruitingProfile)
            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                @if ($person->recruitingProfile->inactive_at)
                    <div class="rounded-xl bg-slate-50 px-3 py-2 sm:col-span-2">
                        <p class="text-xs font-medium text-slate-500">Inactive reason</p>
                        <p class="mt-1 text-sm font-semibold text-slate-950">{{ App\Models\RecruitingProfile::INACTIVE_REASONS[$person->recruitingProfile->inactive_reason] ?? str($person->recruitingProfile->inactive_reason)->replace('_', ' ')->title() }}</p>
                    </div>
                @endif
                @include('people.profile._field', ['person' => $person, 'field' => 'recruiting_stage'])
                @include('people.profile._field', ['person' => $person, 'field' => 'recruiter', 'recruiterOptions' => $recruiterOptions])
                @include('people.profile._field', ['person' => $person, 'field' => 'hs_grad_year'])
                @include('people.profile._field', ['person' => $person, 'field' => 'origin'])
                <div class="sm:col-span-2">@include('people.profile._field', ['person' => $person, 'field' => 'majors_of_interest'])</div>
            </div>

        @else
            <div class="mt-4 rounded-xl border border-dashed border-cyan-200 bg-cyan-50/50 px-4 py-4">
                <p class="text-sm font-semibold text-slate-950">No recruiting profile yet.</p>
                <p class="mt-1 text-xs text-slate-600">Create one when this person should be tracked as a prospect.</p>
            </div>
        @endif
    </section>
    @endif

    @if ($canViewAcademicProfile)
    <section class="rounded-2xl border border-violet-200 bg-white p-4 shadow-sm shadow-violet-950/5">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-violet-50 text-violet-700 ring-1 ring-violet-100"><x-lucide-graduation-cap class="h-4 w-4" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-violet-700">Academic Profile</p>
                    <p class="text-xs text-slate-500">Student status and academic history.</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                @if ($person->hasActiveAcademicProfile())
                    <span class="rounded-full bg-violet-50 px-2.5 py-1 text-xs font-semibold text-violet-700 ring-1 ring-violet-100">Active</span>
                @elseif ($person->academicProfile)
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">Inactive</span>
                @endif
                <x-dropdown align="right" width="w-72" contentClasses="overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-xl shadow-slate-950/10">
                    <x-slot name="trigger"><button type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Academic profile actions"><x-lucide-ellipsis class="h-4 w-4" /></button></x-slot>
                    <x-slot name="content">
                        @if (! $person->academicProfile)
                            <button type="button" hx-get="{{ route('people.profile.profiles.modal.create', [$person, 'academic']) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="block w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">Create profile</button>
                        @elseif ($person->hasActiveAcademicProfile())
                            <details class="relative">
                                <summary class="block cursor-pointer rounded-lg px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Deactivate</summary>
                                <form method="POST" action="{{ route('people.drawer.academic.deactivate', $person) }}" class="space-y-2 px-3 pb-2">
                                    @csrf
                                    <select name="inactive_reason" class="crm-select-dense" required>
                                        <option value="" disabled selected>Choose reason</option>
                                        @foreach (App\Models\AcademicProfile::INACTIVE_REASONS as $reason => $reasonLabel)
                                            <option value="{{ $reason }}">{{ $reasonLabel }}</option>
                                        @endforeach
                                    </select>
                                    <textarea name="note" class="min-h-24 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500" placeholder="Optional note"></textarea>
                                    <button type="submit" class="w-full rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-red-700">Deactivate academic profile</button>
                                </form>
                            </details>
                        @else
                            <span class="block px-3 py-2 text-sm text-slate-500">No actions available</span>
                        @endif
                    </x-slot>
                </x-dropdown>
            </div>
        </div>

        @if ($person->academicProfile)
            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                @if ($person->academicProfile->inactive_at)
                    <div class="rounded-xl bg-slate-50 px-3 py-2 sm:col-span-2">
                        <p class="text-xs font-medium text-slate-500">Inactive reason</p>
                        <p class="mt-1 text-sm font-semibold text-slate-950">{{ App\Models\AcademicProfile::INACTIVE_REASONS[$person->academicProfile->inactive_reason] ?? str($person->academicProfile->inactive_reason)->replace('_', ' ')->title() }}</p>
                    </div>
                @endif
                @include('people.profile._field', ['person' => $person, 'field' => 'academic_status'])
                @include('people.profile._field', ['person' => $person, 'field' => 'pbc_grad_year'])
                @include('people.profile._field', ['person' => $person, 'field' => 'major_studied'])
                @include('people.profile._field', ['person' => $person, 'field' => 'completion_status'])
            </div>
        @else
            <div class="mt-4 rounded-xl border border-dashed border-violet-200 bg-violet-50/50 px-4 py-4">
                <p class="text-sm font-semibold text-slate-950">No academic profile yet.</p>
                <p class="mt-1 text-xs text-slate-600">Use the card menu to create one with starting academic details.</p>
            </div>
        @endif
    </section>
    @endif

    @if ($canViewMinistryProfile)
    <section class="rounded-2xl border border-emerald-200 bg-white p-4 shadow-sm shadow-emerald-950/5">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100"><x-lucide-church class="h-4 w-4" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">Ministry Profile</p>
                    <p class="text-xs text-slate-500">Role, church, and family ministry context.</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                @if ($person->showsMinistryProfile())<span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100">Active</span>@endif
                <x-dropdown align="right" width="w-48" contentClasses="overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-xl shadow-slate-950/10">
                    <x-slot name="trigger"><button type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Ministry profile actions"><x-lucide-ellipsis class="h-4 w-4" /></button></x-slot>
                    <x-slot name="content">
                        @if (! $person->showsMinistryProfile())
                            <button type="button" hx-get="{{ route('people.profile.profiles.modal.create', [$person, 'ministry']) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="block w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">Create profile</button>
                        @else
                            <span class="block px-3 py-2 text-sm text-slate-500">No actions available</span>
                        @endif
                    </x-slot>
                </x-dropdown>
            </div>
        </div>

        @if ($person->showsMinistryProfile())
            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                @include('people.profile._field', ['person' => $person, 'field' => 'ministry_role'])
                @include('people.profile._field', ['person' => $person, 'field' => 'church'])
                @include('people.profile._field', ['person' => $person, 'field' => 'spouse'])
                @include('people.profile._field', ['person' => $person, 'field' => 'spouse_name_unlisted'])
            </div>
        @else
            <div class="mt-4 rounded-xl border border-dashed border-emerald-200 bg-emerald-50/50 px-4 py-4">
                <p class="text-sm font-semibold text-slate-950">No ministry profile yet.</p>
                <p class="mt-1 text-xs text-slate-600">Create one when this person should be tracked with a ministry role.</p>
            </div>
        @endif
    </section>
    @endif

    @if ($canViewGuestSpeakerProfile)
    <section class="rounded-2xl border border-amber-200 bg-white p-4 shadow-sm shadow-amber-950/5">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-700 ring-1 ring-amber-100"><x-lucide-mic class="h-4 w-4" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-amber-700">Guest Speaker Profile</p>
                    <p class="text-xs text-slate-500">Speaker preferences and event usage.</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                @if ($person->guestSpeakerProfile)<span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700 ring-1 ring-amber-100">{{ $person->used_speaker_event_count }} events</span>@endif
                <x-dropdown align="right" width="w-48" contentClasses="overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-xl shadow-slate-950/10">
                    <x-slot name="trigger"><button type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Guest speaker profile actions"><x-lucide-ellipsis class="h-4 w-4" /></button></x-slot>
                    <x-slot name="content">
                        @if (! $person->guestSpeakerProfile)
                            <button type="button" hx-get="{{ route('people.profile.profiles.modal.create', [$person, 'guest_speaker']) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="block w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">Create profile</button>
                        @else
                            <span class="block px-3 py-2 text-sm text-slate-500">No actions available</span>
                        @endif
                    </x-slot>
                </x-dropdown>
            </div>
        </div>

        @if ($person->guestSpeakerProfile)
            <div class="mt-4">
                @include('people.profile._field', ['person' => $person, 'field' => 'guest_speaker'])
            </div>
        @else
            <div class="mt-4 rounded-xl border border-dashed border-amber-200 bg-amber-50/50 px-4 py-4">
                <p class="text-sm font-semibold text-slate-950">No guest speaker profile yet.</p>
                <p class="mt-1 text-xs text-slate-600">Create this when the person can be scheduled or tracked as a speaker.</p>
            </div>
        @endif
    </section>
    @endif
</div>
