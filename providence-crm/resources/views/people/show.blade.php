<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $person->full_name }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ collect($person->roles)->join(', ') ?: 'No roles assigned' }}</p>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('people.edit', $person) }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Edit</a>
                <form method="POST" action="{{ route('people.destroy', $person) }}" onsubmit="return confirm('Delete this person?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary bg-white/10 text-white hover:bg-red-500/80">Delete</button>
                </form>
            </div>
        </div>
    </x-slot>

    @php
        $fullAddress = collect([
            $person->address_street,
            collect([$person->address_city, $person->address_state, $person->address_zip])->filter()->join(', '),
        ])->filter()->join("\n");
    @endphp

    <div class="crm-shell space-y-8">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <section>
                <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
                    <div class="flex h-24 w-24 items-center justify-center rounded-3xl bg-slate-950 text-2xl font-semibold text-white">
                        {{ strtoupper(substr($person->first_name ?: 'P', 0, 1).substr($person->last_name ?: '', 0, 1)) }}
                    </div>
                    <div class="flex-1">
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Personal Information</p>
                        <div class="mt-6 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                            <div>
                                <p class="crm-muted">First name</p>
                                <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->first_name }}</p>
                            </div>
                            <div>
                                <p class="crm-muted">Last name</p>
                                <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->last_name }}</p>
                            </div>
                            @if ($person->gender)
                                <div>
                                    <p class="crm-muted">Gender</p>
                                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ str($person->gender)->title() }}</p>
                                </div>
                            @endif
                            @if ($person->birthday)
                                <div>
                                    <p class="crm-muted">Birthday</p>
                                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->birthday->format('M j, Y') }}</p>
                                </div>
                            @endif
                            @if ($person->email)
                                <div>
                                    <p class="crm-muted">Email</p>
                                    <p class="mt-2 text-slate-700">{{ $person->email }}</p>
                                </div>
                            @endif
                            @if ($person->phone)
                                <div>
                                    <p class="crm-muted">Phone</p>
                                    <p class="mt-2 text-slate-700">{{ $person->phone }}</p>
                                </div>
                            @endif
                            @if ($person->homeChurch)
                                <div>
                                    <p class="crm-muted">Home Church</p>
                                    <p class="mt-2 text-slate-700"><a href="{{ route('churches.show', $person->homeChurch) }}" class="font-semibold text-sky-700">{{ $person->homeChurch->display_name }}</a></p>
                                    <p class="mt-1 text-xs text-slate-500">{{ collect([$person->homeChurch->pastor ? 'Pastor '.$person->homeChurch->pastor : null, collect([$person->homeChurch->address_city, $person->homeChurch->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                                </div>
                            @endif
                            @if ($person->ministry_role_label)
                                <div>
                                    <p class="crm-muted">Ministry role</p>
                                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->ministry_role_label }}</p>
                                </div>
                            @endif
                            @if ($person->spouse)
                                <div>
                                    <p class="crm-muted">Spouse link</p>
                                    <p class="mt-2 text-slate-700"><a href="{{ route('people.show', $person->spouse) }}" class="font-semibold text-sky-700">{{ $person->spouse->full_name }}</a></p>
                                </div>
                            @endif
                            @if ($person->spouse_name_unlisted)
                                <div>
                                    <p class="crm-muted">Spouse name (unlisted)</p>
                                    <p class="mt-2 text-slate-700">{{ $person->spouse_name_unlisted }}</p>
                                </div>
                            @endif
                            @if ($fullAddress !== '')
                                <div class="md:col-span-2 xl:col-span-4">
                                    <p class="crm-muted">Address</p>
                                    <p class="mt-2 whitespace-pre-line text-slate-700">{{ $fullAddress }}</p>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </section>
        </div>

        @if ($person->has_providence_profile)
            <section class="crm-panel p-6 sm:p-8">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Providence Profile</p>
                    <div class="sm:text-right">
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Last activity</p>
                        <p class="mt-1 text-sm font-medium text-slate-700">{{ optional($person->last_activity_date)->format('M j, Y') ?: 'No activity yet' }}</p>
                    </div>
                </div>
                <div class="mt-6 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                    @if ($person->relationship_status && $person->relationship_status !== 'never_attended')
                        <div>
                            <p class="crm-muted">Providence status</p>
                            <p class="mt-2 text-lg font-semibold text-slate-950">{{ str($person->relationship_status)->replace('_', ' ')->title() }}</p>
                        </div>
                    @endif
                    @if ($person->recruitedChurch)
                        <div>
                            <p class="crm-muted">Recruited Church</p>
                            <p class="mt-2 text-slate-700"><a href="{{ route('churches.show', $person->recruitedChurch) }}" class="font-semibold text-sky-700">{{ $person->recruitedChurch->display_name }}</a></p>
                            <p class="mt-1 text-xs text-slate-500">{{ collect([$person->recruitedChurch->pastor ? 'Pastor '.$person->recruitedChurch->pastor : null, collect([$person->recruitedChurch->address_city, $person->recruitedChurch->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                        </div>
                    @endif

                    @if ($person->showsRecruitingProfile())
                        @if ($person->hs_grad_year)
                            <div>
                                <p class="crm-muted">HS Grad Year</p>
                                <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->hs_grad_year }}</p>
                            </div>
                        @endif
                        @if ($person->interest_level)
                            <div>
                                <p class="crm-muted">Interest Level</p>
                                <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->interest_level }}</p>
                            </div>
                        @endif
                        @if ($person->origin)
                            <div>
                                <p class="crm-muted">Origin</p>
                                <p class="mt-2 text-lg font-semibold text-slate-950">{{ str($person->origin)->replace('_', ' ')->title() }}</p>
                            </div>
                        @endif
                        @if (collect($person->majors_of_interest)->filter()->isNotEmpty())
                            <div class="md:col-span-2 xl:col-span-4">
                                <p class="crm-muted">Majors of interest</p>
                                <p class="mt-2 text-slate-700">{{ collect($person->majors_of_interest)->join(', ') }}</p>
                            </div>
                        @endif
                    @endif
                </div>

                @if ($person->showsProvidenceAttendeeProfile() && $person->hasProvidenceRecruitingHistory())
                    <details class="mt-8 rounded-2xl border border-slate-200 px-5 py-4">
                        <summary class="cursor-pointer text-sm font-semibold text-sky-700">Earlier Recruiting Details</summary>
                        <div class="mt-5 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                            @if ($person->hs_grad_year)
                                <div>
                                    <p class="crm-muted">HS Grad Year</p>
                                    <p class="mt-2 text-slate-700">{{ $person->hs_grad_year }}</p>
                                </div>
                            @endif
                            @if ($person->interest_level)
                                <div>
                                    <p class="crm-muted">Interest Level</p>
                                    <p class="mt-2 text-slate-700">{{ $person->interest_level }}</p>
                                </div>
                            @endif
                            @if ($person->origin)
                                <div>
                                    <p class="crm-muted">Origin</p>
                                    <p class="mt-2 text-slate-700">{{ str($person->origin)->replace('_', ' ')->title() }}</p>
                                </div>
                            @endif
                            @if (collect($person->majors_of_interest)->filter()->isNotEmpty())
                                <div class="md:col-span-2 xl:col-span-4">
                                    <p class="crm-muted">Majors of interest</p>
                                    <p class="mt-2 text-slate-700">{{ collect($person->majors_of_interest)->join(', ') }}</p>
                                </div>
                            @endif
                        </div>
                    </details>
                @endif
            </section>
        @endif

        @if ($person->showsProvidenceAttendeeProfile())
            <section class="crm-panel p-6 sm:p-8">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Providence Attendee</p>
                <div class="mt-6 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                    @if ($person->completion_status)
                        <div>
                            <p class="crm-muted">Completion status</p>
                            <p class="mt-2 text-lg font-semibold text-slate-950">{{ str($person->completion_status)->replace('_', ' ')->title() }}</p>
                        </div>
                    @endif
                    @if ($person->pbc_grad_year)
                        <div>
                            <p class="crm-muted">PBC grad year</p>
                            <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->pbc_grad_year }}</p>
                        </div>
                    @endif
                    @if ($person->major_studied)
                        <div>
                            <p class="crm-muted">Major studied</p>
                            <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->major_studied }}</p>
                        </div>
                    @endif
                </div>
            </section>
        @endif

    </div>
</x-app-layout>
