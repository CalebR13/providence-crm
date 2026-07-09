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
                            @if ($person->maiden_name)
                                <div>
                                    <p class="crm-muted">Maiden name</p>
                                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->maiden_name }}</p>
                                </div>
                            @endif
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
                                    <p class="mt-2 text-slate-700">{{ $person->formatted_phone }}</p>
                                </div>
                            @endif
                            @if ($person->homeChurch)
                                <div>
                                    <p class="crm-muted">Church</p>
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

        @if ($person->showsRecruitingProfile())
            <section class="crm-panel p-6 sm:p-8">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Recruiting Profile</p>
                    <div class="sm:text-right">
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Last activity</p>
                        <p class="mt-1 text-sm font-medium text-slate-700">{{ optional($person->last_activity_date)->format('M j, Y') ?: 'No activity yet' }}</p>
                    </div>
                </div>
                <div class="mt-6 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                    @if ($person->recruitingProfile?->inactive_at)
                        <div>
                            <p class="crm-muted">Recruiting state</p>
                            <p class="mt-2 text-lg font-semibold text-slate-950">Inactive</p>
                            @if ($person->recruitingProfile->inactive_reason)
                                <p class="mt-1 text-sm text-slate-500">{{ App\Models\RecruitingProfile::INACTIVE_REASONS[$person->recruitingProfile->inactive_reason] ?? str($person->recruitingProfile->inactive_reason)->replace('_', ' ')->title() }}</p>
                            @endif
                        </div>
                    @endif
                    <div>
                        <p class="crm-muted">Recruiter</p>
                        <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->recruitingProfile?->recruiter?->name ?: 'Unassigned' }}</p>
                    </div>

                    @if ($person->showsRecruitingProfile())
                        @if ($person->effectiveHsGradYear())
                            <div>
                                <p class="crm-muted">HS Grad Year</p>
                                <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->effectiveHsGradYear() }}</p>
                            </div>
                        @endif
                        @if ($person->effectiveInterestLevel())
                            <div>
                                <p class="crm-muted">Interest Level</p>
                                <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->effectiveInterestLevel() }}</p>
                            </div>
                        @endif
                        @if ($person->effectiveOrigin())
                            <div>
                                <p class="crm-muted">Origin</p>
                                <p class="mt-2 text-lg font-semibold text-slate-950">{{ str($person->effectiveOrigin())->replace('_', ' ')->title() }}</p>
                            </div>
                        @endif
                        @if (collect($person->effectiveMajorsOfInterest())->filter()->isNotEmpty())
                            <div class="md:col-span-2 xl:col-span-4">
                                <p class="crm-muted">Majors of interest</p>
                                <p class="mt-2 text-slate-700">{{ collect($person->effectiveMajorsOfInterest())->join(', ') }}</p>
                            </div>
                        @endif
                    @endif
                </div>

                @if ($person->showsAcademicProfile() && $person->hasRecruitingHistory())
                    <details class="mt-8 rounded-2xl border border-slate-200 px-5 py-4">
                        <summary class="cursor-pointer text-sm font-semibold text-sky-700">Earlier Recruiting Details</summary>
                        <div class="mt-5 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                            @if ($person->effectiveHsGradYear())
                                <div>
                                    <p class="crm-muted">HS Grad Year</p>
                                    <p class="mt-2 text-slate-700">{{ $person->effectiveHsGradYear() }}</p>
                                </div>
                            @endif
                            @if ($person->effectiveInterestLevel())
                                <div>
                                    <p class="crm-muted">Interest Level</p>
                                    <p class="mt-2 text-slate-700">{{ $person->effectiveInterestLevel() }}</p>
                                </div>
                            @endif
                            @if ($person->effectiveOrigin())
                                <div>
                                    <p class="crm-muted">Origin</p>
                                    <p class="mt-2 text-slate-700">{{ str($person->effectiveOrigin())->replace('_', ' ')->title() }}</p>
                                </div>
                            @endif
                            @if (collect($person->effectiveMajorsOfInterest())->filter()->isNotEmpty())
                                <div class="md:col-span-2 xl:col-span-4">
                                    <p class="crm-muted">Majors of interest</p>
                                    <p class="mt-2 text-slate-700">{{ collect($person->effectiveMajorsOfInterest())->join(', ') }}</p>
                                </div>
                            @endif
                        </div>
                    </details>
                @endif
            </section>
        @endif

        @if ($person->showsAcademicProfile())
            <section class="crm-panel p-6 sm:p-8">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Academic Profile</p>
                <div class="mt-6 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                    @if ($person->effectiveCompletionStatus())
                        <div>
                            <p class="crm-muted">Completion status</p>
                            <p class="mt-2 text-lg font-semibold text-slate-950">{{ str($person->effectiveCompletionStatus())->replace('_', ' ')->title() }}</p>
                        </div>
                    @endif
                    @if ($person->effectivePbcGradYear())
                        <div>
                            <p class="crm-muted">PBC grad year</p>
                            <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->effectivePbcGradYear() }}</p>
                        </div>
                    @endif
                    @if ($person->effectiveMajorStudied())
                        <div>
                            <p class="crm-muted">Major studied</p>
                            <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->effectiveMajorStudied() }}</p>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        @php($churchAffiliationHistory = $person->churchAffiliationHistory())
        @if ($churchAffiliationHistory->isNotEmpty())
            <section class="crm-panel p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Ministry History</p>
                        <p class="mt-1 text-sm text-slate-500">Church roles and dates we have recorded for this person.</p>
                    </div>
                    <span class="crm-chip">{{ $churchAffiliationHistory->count() }}</span>
                </div>

                <div class="mt-6 space-y-3">
                    @foreach ($churchAffiliationHistory as $affiliation)
                        @php($location = $affiliation->church ? collect([$affiliation->church->address_city, $affiliation->church->address_state])->filter()->join(', ') : null)
                        <article class="rounded-2xl border border-slate-200 bg-white px-5 py-4">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <p class="font-semibold text-slate-950">{{ App\Models\Person::ministryRoleLabel($affiliation->role) }}</p>
                                    <p class="mt-1 text-sm text-slate-700">
                                        @if ($affiliation->church)
                                            <a href="{{ route('churches.show', $affiliation->church) }}" class="font-semibold text-sky-700">{{ $affiliation->church->display_name }}</a>
                                        @else
                                            Unknown church
                                        @endif
                                    </p>
                                    @if ($location)
                                        <p class="mt-1 text-xs text-slate-500">{{ $location }}</p>
                                    @endif
                                </div>
                                <div class="sm:text-right">
                                    <p class="text-sm font-semibold text-slate-800">{{ $affiliation->dateRangeLabel() }}</p>
                                    @if ($affiliation->tenureLabel())
                                        <p class="mt-1 text-xs font-semibold text-emerald-700">{{ $affiliation->tenureLabel() }}</p>
                                    @endif
                                    @if ($affiliation->is_current)
                                        <span class="mt-2 inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100">Current</span>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="crm-panel p-6 sm:p-8">
            <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Timeline</p>

                    <div class="mt-6 space-y-4">
                        @forelse ($timelineItems as $item)
                            <article class="rounded-2xl border border-slate-200 bg-white px-5 py-4">
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div>
                                        <p class="text-sm font-semibold text-slate-950">{{ $item['label'] }}</p>
                                        @if ($item['meta'])
                                            <p class="mt-1 text-xs font-medium uppercase tracking-[0.14em] text-slate-400">{{ $item['meta'] }}</p>
                                        @endif
                                    </div>
                                    <p class="text-sm text-slate-500">{{ $item['occurred_at_display'] ?? 'Undated' }}</p>
                                </div>
                                @if ($item['body'])
                                    <x-markdown-render :content="$item['body']" :format="$item['format'] ?? 'markdown'" class="mt-3 text-sm leading-6 text-slate-700" />
                                @endif
                            </article>
                        @empty
                            <div class="rounded-2xl border border-dashed border-slate-300 px-5 py-8 text-center text-sm text-slate-500">
                                No timeline activity has been recorded for this person yet.
                            </div>
                        @endforelse
                    </div>
                </div>

                <div>
                    <form method="POST" action="{{ route('people.notes.store', $person) }}" class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                        @csrf
                        <p class="text-sm font-semibold text-slate-950">Add note</p>
                        <p class="mt-1 text-sm text-slate-600">Notes are stored as authored timeline records.</p>
                        <div class="mt-4">
                            <x-markdown-editor id="body" name="body" :value="old('body')" :required="true" :rows="6" placeholder="Write a note..." />
                            <x-input-error :messages="$errors->get('body')" class="mt-2" />
                        </div>
                        <button type="submit" class="crm-button-primary mt-4">Add note</button>
                    </form>
                </div>
            </div>
        </section>

    </div>
</x-app-layout>
