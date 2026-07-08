@php
    $fullAddress = collect([
        $person->address_street,
        collect([$person->address_city, $person->address_state, $person->address_zip])->filter()->join(', '),
    ])->filter()->join("\n");
    $initials = strtoupper(substr($person->first_name ?: 'P', 0, 1).substr($person->last_name ?: '', 0, 1));
    $activeTags = $person->tags->filter->isActive()->values();
    $inactiveTags = $person->tags->reject->isActive()->values();
    $profileSummaries = collect($person->profileSummaries());
    $roleSummary = collect($person->roles)->join(', ') ?: ($person->ministry_role_label ?: 'No profiles assigned');
    $homeChurchAddress = $person->homeChurch ? collect([
        $person->homeChurch->address_street,
        collect([$person->homeChurch->address_city, $person->homeChurch->address_state, $person->homeChurch->address_zip])->filter()->join(', '),
    ])->filter()->join("\n") : null;
    $timelineItems = collect($timelineItems ?? []);
    $recentActivityItems = $timelineItems->whereIn('type', ['activity', 'attendance'])->take(6)->values();
    $noteItems = $timelineItems->where('type', 'note')->take(4)->values();
    $hasProfileSnapshot = $person->showsRecruitingProfile()
        || $person->showsAcademicProfile()
        || $person->showsMinistryProfile()
        || $person->guestSpeakerProfile;
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl" data-drawer-key="people:{{ $person->id }}">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 shadow-sm shadow-slate-950/5 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div class="flex min-w-0 items-start gap-3">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-slate-950 text-sm font-bold text-white shadow-sm shadow-slate-950/20">{{ $initials }}</div>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Person</p>
                    <h3 class="truncate text-xl font-semibold text-slate-950">{{ $person->full_name }}</h3>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @forelse ($profileSummaries as $summary)
                            <span @class([
                                'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1',
                                'bg-cyan-50 text-cyan-800 ring-cyan-200' => $summary['tone'] === 'recruiting',
                                'bg-emerald-50 text-emerald-800 ring-emerald-200' => $summary['tone'] === 'ministry',
                                'bg-violet-50 text-violet-800 ring-violet-200' => $summary['tone'] === 'academic',
                                'bg-amber-50 text-amber-800 ring-amber-200' => $summary['tone'] === 'speaker',
                                'bg-slate-100 text-slate-700 ring-slate-200' => ! in_array($summary['tone'], ['recruiting', 'ministry', 'academic', 'speaker'], true),
                            ])>{{ collect([$summary['label'], $summary['detail']])->filter()->join(': ') }}</span>
                        @empty
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">{{ $roleSummary }}</span>
                        @endforelse
                    </div>
                </div>
            </div>
            <button type="button" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-950" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <a href="{{ route('people.edit', $person) }}" hx-get="{{ route('people.drawer.edit', $person) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary gap-2">
                <x-lucide-pencil class="h-4 w-4" />
                <span>Edit</span>
            </a>
            <a href="{{ route('people.show', $person) }}" class="crm-button-secondary gap-2">
                <x-lucide-external-link class="h-4 w-4" />
                <span>Full profile</span>
            </a>
        </div>
    </div>

    <div class="space-y-4 p-5 text-sm text-slate-700">
        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-sky-50 text-sky-700 ring-1 ring-sky-100"><x-lucide-user class="h-4 w-4" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Person Info</p>
                    <p class="text-xs text-slate-500">Contact details and essentials.</p>
                </div>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div class="flex items-start gap-3 rounded-xl bg-slate-50 px-3 py-2.5">
                    <x-lucide-mail class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-slate-500">Email</p>
                        <p class="mt-0.5 break-words font-semibold text-slate-950">{{ $person->email ?: 'No email' }}</p>
                    </div>
                </div>
                <div class="flex items-start gap-3 rounded-xl bg-slate-50 px-3 py-2.5">
                    <x-lucide-phone class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-slate-500">Phone</p>
                        <p class="mt-0.5 font-semibold text-slate-950">{{ $person->formatted_phone ?: 'No phone' }}</p>
                    </div>
                </div>
                <div class="flex items-start gap-3 rounded-xl bg-slate-50 px-3 py-2.5">
                    <x-lucide-user class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-slate-500">Gender</p>
                        <p class="mt-0.5 font-semibold text-slate-950">{{ $person->gender ? str($person->gender)->title() : 'N/A' }}</p>
                    </div>
                </div>
                <div class="flex items-start gap-3 rounded-xl bg-slate-50 px-3 py-2.5">
                    <x-lucide-calendar-days class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-slate-500">Birthday</p>
                        <p class="mt-0.5 font-semibold text-slate-950">{{ optional($person->birthday)->format('M j, Y') ?: 'N/A' }}</p>
                    </div>
                </div>
                <div class="flex items-start gap-3 rounded-xl bg-slate-50 px-3 py-2.5 sm:col-span-2">
                    <x-lucide-map-pin class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-slate-500">Address</p>
                        <p class="mt-0.5 whitespace-pre-line font-semibold text-slate-950">{{ $fullAddress ?: 'N/A' }}</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-church class="h-4 w-4" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Church</p>
                    <p class="text-xs text-slate-500">Primary church connection.</p>
                </div>
            </div>

            <div class="mt-4 rounded-xl bg-slate-50 px-4 py-3">
                @if ($person->homeChurch)
                    <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="font-semibold text-sky-700 hover:text-sky-800">{{ $person->homeChurch->display_name }}</a>
                    <div class="mt-2 space-y-1 text-xs text-slate-500">
                        @if ($person->homeChurch->pastor)
                            <p class="flex items-center gap-1.5"><x-lucide-user class="h-3.5 w-3.5" /> Pastor {{ $person->homeChurch->pastor }}</p>
                        @endif
                        @if ($homeChurchAddress)
                            <p class="flex items-start gap-1.5"><x-lucide-map-pin class="mt-0.5 h-3.5 w-3.5" /> <span class="whitespace-pre-line">{{ $homeChurchAddress }}</span></p>
                        @endif
                    </div>
                @else
                    <p class="font-semibold text-slate-950">Unassigned</p>
                    <p class="mt-1 text-xs text-slate-500">No church is linked to this person yet.</p>
                @endif
            </div>
        </section>

        @if ($hasProfileSnapshot)
            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-violet-50 text-violet-700 ring-1 ring-violet-100"><x-lucide-target class="h-4 w-4" /></span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Profile Snapshot</p>
                            <p class="text-xs text-slate-500">Current profile signals for quick decisions.</p>
                        </div>
                    </div>
                    <div class="rounded-xl bg-slate-50 px-3 py-2 sm:text-right">
                        <p class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-slate-400">Last activity</p>
                        <p class="mt-0.5 text-xs font-semibold text-slate-700">{{ optional($person->last_activity_date)->format('M j, Y') ?: 'No recorded activity' }}</p>
                    </div>
                </div>

                @if ($person->showsRecruitingProfile())
                    <div class="mt-4 border-t border-slate-100 pt-4 first:mt-0 first:border-t-0 first:pt-0">
                        <p class="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"><x-lucide-target class="h-3.5 w-3.5" /> Recruiting</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @if ($person->recruitingProfile?->inactive_at)
                                <div>
                                    <p class="crm-muted">Recruiting state</p>
                                    <p class="mt-1 font-semibold text-slate-950">Inactive</p>
                                    @if ($person->recruitingProfile->inactive_reason)
                                        <p class="mt-0.5 text-xs text-slate-500">{{ App\Models\RecruitingProfile::INACTIVE_REASONS[$person->recruitingProfile->inactive_reason] ?? str($person->recruitingProfile->inactive_reason)->replace('_', ' ')->title() }}</p>
                                    @endif
                                </div>
                            @endif
                            <div>
                                <p class="crm-muted">Interest</p>
                                <p class="mt-1 font-semibold text-slate-950">{{ $person->effectiveInterestLevel() ?: 'N/A' }}</p>
                            </div>
                            <div>
                                <p class="crm-muted">Recruiter</p>
                                <p class="mt-1 font-semibold text-slate-950">{{ $person->recruitingProfile?->recruiter?->name ?: 'Unassigned' }}</p>
                            </div>
                            <div>
                                <p class="crm-muted">HS Grad</p>
                                <p class="mt-1 font-semibold text-slate-950">{{ collect([$person->effectiveHsGradYear(), $person->recruitingProfile?->grade ? 'Grade '.$person->recruitingProfile->grade : null])->filter()->join(' · ') ?: 'N/A' }}</p>
                            </div>
                            <div>
                                <p class="crm-muted">Origin</p>
                                <p class="mt-1 font-semibold text-slate-950">{{ $person->effectiveOrigin() ? str($person->effectiveOrigin())->replace('_', ' ')->title() : 'N/A' }}</p>
                            </div>
                            @if (collect($person->effectiveMajorsOfInterest())->filter()->isNotEmpty())
                                <div class="sm:col-span-2">
                                    <p class="crm-muted">Majors of interest</p>
                                    <p class="mt-1 font-semibold text-slate-950">{{ collect($person->effectiveMajorsOfInterest())->join(', ') }}</p>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($person->showsAcademicProfile())
                    <div class="mt-4 border-t border-slate-100 pt-4 first:mt-0 first:border-t-0 first:pt-0">
                        <p class="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"><x-lucide-graduation-cap class="h-3.5 w-3.5" /> Academic</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <p class="crm-muted">Student status</p>
                                <p class="mt-1 font-semibold text-slate-950">{{ $person->effectiveStudentStatus() ? str($person->effectiveStudentStatus())->replace('_', ' ')->title() : 'N/A' }}</p>
                            </div>
                            <div>
                                <p class="crm-muted">PBC Grad</p>
                                <p class="mt-1 font-semibold text-slate-950">{{ $person->effectivePbcGradYear() ?: 'N/A' }}</p>
                            </div>
                            @if ($person->effectiveCompletionStatus())
                                <div>
                                    <p class="crm-muted">Completion</p>
                                    <p class="mt-1 font-semibold text-slate-950">{{ str($person->effectiveCompletionStatus())->replace('_', ' ')->title() }}</p>
                                </div>
                            @endif
                            @if ($person->effectiveMajorStudied())
                                <div>
                                    <p class="crm-muted">Major studied</p>
                                    <p class="mt-1 font-semibold text-slate-950">{{ $person->effectiveMajorStudied() }}</p>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($person->showsMinistryProfile())
                    <div class="mt-4 border-t border-slate-100 pt-4 first:mt-0 first:border-t-0 first:pt-0">
                        <p class="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"><x-lucide-church class="h-3.5 w-3.5" /> Ministry</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @if ($person->ministry_role_label)
                                <div>
                                    <p class="crm-muted">Role</p>
                                    <p class="mt-1 font-semibold text-slate-950">{{ $person->ministry_role_label }}</p>
                                </div>
                            @endif
                            @if ($person->spouse || $person->spouse_name_unlisted)
                                <div>
                                    <p class="crm-muted">Spouse</p>
                                    @if ($person->spouse)
                                        <a href="{{ route('people.show', $person->spouse) }}" hx-get="{{ route('people.drawer', $person->spouse) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->spouse->id }}" class="mt-1 block font-semibold text-sky-700 hover:text-sky-800">{{ $person->spouse->full_name }}</a>
                                    @else
                                        <p class="mt-1 font-semibold text-slate-950">{{ $person->spouse_name_unlisted }}</p>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($person->guestSpeakerProfile)
                    <div class="mt-4 border-t border-slate-100 pt-4 first:mt-0 first:border-t-0 first:pt-0">
                        <p class="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"><x-lucide-mic class="h-3.5 w-3.5" /> Guest Speaker</p>
                        <p class="text-sm font-semibold text-slate-950">Guest speaker profile on file.</p>
                    </div>
                @endif
            </section>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100"><x-lucide-activity class="h-4 w-4" /></span>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Recent Activity</p>
                        <p class="text-xs text-slate-500">Latest outreach and event signals.</p>
                    </div>
                </div>
                <span class="crm-chip">{{ $recentActivityItems->count() }}</span>
            </div>

            <div class="mt-4 max-h-72 space-y-3 overflow-y-auto pr-1">
                @forelse ($recentActivityItems as $item)
                    <article class="rounded-xl border border-slate-100 bg-slate-50 px-3 py-3">
                        <div class="flex items-start gap-3">
                            <span class="mt-0.5 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-slate-500 ring-1 ring-slate-200">
                                @if ($item['type'] === 'attendance')
                                    <x-lucide-calendar-check class="h-3.5 w-3.5" />
                                @else
                                    <x-lucide-activity class="h-3.5 w-3.5" />
                                @endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                                    <p class="font-semibold text-slate-950">{{ $item['label'] }}</p>
                                    <p class="text-xs font-medium text-slate-500">{{ optional($item['occurred_at'])->format('M j, Y g:i A') ?: 'Undated' }}</p>
                                </div>
                                @if ($item['meta'])
                                    <p class="mt-1 text-xs font-medium uppercase tracking-[0.12em] text-slate-400">{{ $item['meta'] }}</p>
                                @endif
                                @if ($item['body'])
                                    <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $item['body'] }}</p>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">No recent activity has been recorded.</div>
                @endforelse
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-700 ring-1 ring-amber-100"><x-lucide-sticky-note class="h-4 w-4" /></span>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Notes</p>
                        <p class="text-xs text-slate-500">Recent authored notes and legacy context.</p>
                    </div>
                </div>
                <span class="crm-chip">{{ $noteItems->count() }}</span>
            </div>

            <div class="mt-4 max-h-64 space-y-3 overflow-y-auto pr-1">
                @forelse ($noteItems as $item)
                    <article class="rounded-xl border border-amber-100 bg-amber-50/50 px-3 py-3">
                        <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                            <p class="font-semibold text-slate-950">{{ $item['label'] }}</p>
                            <p class="text-xs font-medium text-slate-500">{{ optional($item['occurred_at'])->format('M j, Y g:i A') ?: 'Undated' }}</p>
                        </div>
                        @if ($item['meta'])
                            <p class="mt-1 text-xs font-medium uppercase tracking-[0.12em] text-amber-700/70">{{ $item['meta'] }}</p>
                        @endif
                        <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $item['body'] }}</p>
                    </article>
                @empty
                    <div class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">No notes yet.</div>
                @endforelse
            </div>
        </section>

        @if ($activeTags->isNotEmpty() || $inactiveTags->isNotEmpty())
            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 text-slate-600 ring-1 ring-slate-200"><x-lucide-tags class="h-4 w-4" /></span>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Tags</p>
                        <p class="text-xs text-slate-500">Active tags stay visible; inactive tags are collapsed.</p>
                    </div>
                </div>

                @if ($activeTags->isNotEmpty())
                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($activeTags as $tag)
                            <span class="rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700 ring-1 ring-sky-100">{{ $tag->name }}</span>
                        @endforeach
                    </div>
                @else
                    <p class="mt-4 text-sm text-slate-500">No active tags.</p>
                @endif

                @if ($inactiveTags->isNotEmpty())
                    <details class="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <summary class="cursor-pointer text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Show inactive tags</summary>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($inactiveTags as $tag)
                                <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-slate-500 ring-1 ring-slate-200">{{ $tag->name }} <span class="font-medium">Inactive</span></span>
                            @endforeach
                        </div>
                    </details>
                @endif
            </section>
        @endif
    </div>
</aside>
