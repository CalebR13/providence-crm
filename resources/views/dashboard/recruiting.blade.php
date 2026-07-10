@php
    $currentUser = request()->user();
    $assignedToMeHref = route('recruiting.index', ['recruiter_ids' => [$currentUser->id]]);
    $unassignedHref = route('recruiting.index', ['recruiter_status' => 'unassigned']);
    $missingContactHref = route('recruiting.index', ['has_email' => 'no', 'has_phone' => 'no']);
    $appliedHref = route('recruiting.index', ['interest_level' => 'Applied']);
    $allProspectsHref = route('recruiting.index');
    $quietMineHref = route('recruiting.index', ['recruiter_ids' => [$currentUser->id], 'sort' => 'last_activity_date', 'direction' => 'asc']);
    $stageBadgeClasses = fn (?string $level) => match ($level) {
        'Applied' => 'bg-sky-50 text-sky-800 ring-sky-200',
        'Committed' => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
        'Engaged' => 'bg-cyan-50 text-cyan-800 ring-cyan-200',
        'Not Interested' => 'bg-slate-100 text-slate-600 ring-slate-200',
        default => 'bg-white text-slate-700 ring-slate-200',
    };
    $activityIcon = fn (?string $type, ?string $category) => match ($type) {
        'call' => 'phone',
        'email' => 'mail',
        'text_sms' => 'message-square',
        'event' => 'calendar-days',
        'meeting' => 'users',
        'campus_visit', 'church_presentation', 'info_session', 'pbc_tour', 'tour_stop' => 'map-pin',
        default => match ($category) {
            'communication' => 'message-square',
            'visit' => 'map-pin',
            'outreach' => 'target',
            default => 'activity',
        },
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex min-w-0 items-start gap-3">
                <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-cyan-400/15 text-cyan-100 ring-1 ring-cyan-300/30">
                    <x-lucide-target class="h-5 w-5" />
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.22em] text-cyan-100/70">Recruiting Desk</p>
                    <h2 class="mt-1 text-2xl font-semibold text-white">Recruiting dashboard</h2>
                    <p class="mt-1 max-w-2xl text-sm text-slate-300">Prioritize follow-up, assignment gaps, and stage movement without leaving the dashboard.</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-new-record-button :href="route('activities.create')" type="activity" variant="dark-secondary" label="Log Activity" />
                <x-new-record-button :href="route('people.create')" variant="dark-secondary" label="New Recruit" />
            </div>
        </div>
    </x-slot>

    <div class="crm-shell space-y-3">
        <div class="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2">
            <a href="{{ $assignedToMeHref }}" class="crm-panel-dense group flex items-center gap-3 p-3 transition hover:border-cyan-300 hover:bg-cyan-50">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100 group-hover:bg-white"><x-lucide-user-check class="h-5 w-5" /></span>
                <span class="min-w-0">
                    <span class="block truncate text-xs font-semibold uppercase text-slate-500">Assigned to Me</span>
                    <span class="block text-2xl font-semibold leading-7 text-slate-950">{{ number_format($stats['assigned_to_me']) }}</span>
                </span>
            </a>
            <a href="{{ $quietMineHref }}" class="crm-panel-dense group flex items-center gap-3 p-3 transition hover:border-amber-300 hover:bg-amber-50">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-700 ring-1 ring-amber-100 group-hover:bg-white"><x-lucide-clock class="h-5 w-5" /></span>
                <span class="min-w-0">
                    <span class="block truncate text-xs font-semibold uppercase text-slate-500">Quiet 30d</span>
                    <span class="block text-2xl font-semibold leading-7 text-slate-950">{{ number_format($stats['quiet_mine']) }}</span>
                </span>
            </a>
            <a href="{{ $unassignedHref }}" class="crm-panel-dense group flex items-center gap-3 p-3 transition hover:border-sky-300 hover:bg-sky-50">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-700 ring-1 ring-sky-100 group-hover:bg-white"><x-lucide-users class="h-5 w-5" /></span>
                <span class="min-w-0">
                    <span class="block truncate text-xs font-semibold uppercase text-slate-500">Unassigned</span>
                    <span class="block text-2xl font-semibold leading-7 text-slate-950">{{ number_format($stats['unassigned_recruiter']) }}</span>
                </span>
            </a>
            <a href="{{ $missingContactHref }}" class="crm-panel-dense group flex items-center gap-3 p-3 transition hover:border-rose-300 hover:bg-rose-50">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-700 ring-1 ring-rose-100 group-hover:bg-white"><x-lucide-phone class="h-5 w-5" /></span>
                <span class="min-w-0">
                    <span class="block truncate text-xs font-semibold uppercase text-slate-500">Missing Contact</span>
                    <span class="block text-2xl font-semibold leading-7 text-slate-950">{{ number_format($stats['missing_contact']) }}</span>
                </span>
            </a>
            <a href="{{ $appliedHref }}" class="crm-panel-dense group flex items-center gap-3 p-3 transition hover:border-emerald-300 hover:bg-emerald-50">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100 group-hover:bg-white"><x-lucide-check-circle class="h-5 w-5" /></span>
                <span class="min-w-0">
                    <span class="block truncate text-xs font-semibold uppercase text-slate-500">Applied</span>
                    <span class="block text-2xl font-semibold leading-7 text-slate-950">{{ number_format($stats['applied']) }}</span>
                </span>
            </a>
        </div>

        <div class="grid min-h-0 gap-3 xl:grid-cols-[minmax(0,1.5fr)_minmax(21rem,0.8fr)]">
            <section class="crm-panel-dense overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-target class="h-4 w-4" /></span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Needs Attention</p>
                            <p class="text-xs text-slate-500">Assigned recruits with stale contact, contact gaps, or late-stage movement.</p>
                        </div>
                    </div>
                    <a href="{{ $assignedToMeHref }}" class="crm-chip hover:border-sky-300 hover:bg-sky-50">View mine</a>
                </div>

                <div class="grid gap-2 p-3 lg:grid-cols-2">
                    @forelse ($attentionRecruits as $person)
                        @php
                            $level = $person->effectiveInterestLevel();
                            $missingContact = blank($person->email) && blank($person->phone);
                            $quiet = ! $person->last_activity_date || $person->last_activity_date->toDateString() <= $staleCutoff;
                            $grade = $person->recruitingProfile?->grade;
                        @endphp
                        <article class="group rounded-xl border border-slate-200 bg-white p-3 shadow-sm shadow-slate-950/5 transition hover:border-cyan-200 hover:bg-cyan-50/30">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', ['person' => $person, 'snapshot' => 'recruiting']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="truncate text-sm font-semibold text-slate-950 hover:text-sky-700">{{ $person->full_name }}</a>
                                    <div class="mt-1 flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-slate-500">
                                        <span>{{ $level ?: 'No stage' }}</span>
                                        @if ($grade)<span aria-hidden="true">&middot;</span><span>{{ $grade }} grade</span>@endif
                                        @if ($person->homeChurch)<span aria-hidden="true">&middot;</span><span class="truncate">{{ $person->homeChurch->shortened_name }}</span>@endif
                                    </div>
                                </div>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 {{ $stageBadgeClasses($level) }}">{{ $level ?: 'Stage' }}</span>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @if ($quiet)
                                    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-amber-100">{{ $person->last_activity_date ? 'Quiet since '.$person->last_activity_date->format('M j') : 'No activity' }}</span>
                                @endif
                                @if ($missingContact)
                                    <span class="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700 ring-1 ring-rose-100">Missing contact</span>
                                @endif
                                @if ($person->email)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-50 px-2 py-0.5 text-[11px] font-semibold text-slate-600 ring-1 ring-slate-200"><x-lucide-mail class="h-3 w-3" /> Email</span>
                                @endif
                                @if ($person->phone)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-50 px-2 py-0.5 text-[11px] font-semibold text-slate-600 ring-1 ring-slate-200"><x-lucide-phone class="h-3 w-3" /> Phone</span>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500 lg:col-span-2">No assigned recruits need attention right now.</div>
                    @endforelse
                </div>
            </section>

            <section class="crm-panel-dense overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-sky-50 text-sky-700 ring-1 ring-sky-100"><x-lucide-activity class="h-4 w-4" /></span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Pipeline</p>
                            <p class="text-xs text-slate-500">Active recruiting stage distribution.</p>
                        </div>
                    </div>
                    <a href="{{ $allProspectsHref }}" class="crm-chip hover:border-sky-300 hover:bg-sky-50">{{ number_format($stats['active_recruits']) }}</a>
                </div>
                <div class="space-y-2 p-3">
                    @foreach ($pipeline as $level)
                        <a href="{{ $level['href'] }}" class="block rounded-xl border border-slate-200 bg-white px-3 py-2 transition hover:border-sky-200 hover:bg-sky-50/50">
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="font-semibold text-slate-700">{{ $level['level'] }}</span>
                                <span class="font-semibold text-slate-950">{{ number_format($level['count']) }}</span>
                            </div>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-cyan-600" style="width: {{ (int) round(($level['count'] / $pipelineMax) * 100) }}%"></div>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        </div>

        <div class="grid gap-3 xl:grid-cols-3">
            <section class="crm-panel-dense overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-sky-50 text-sky-700 ring-1 ring-sky-100"><x-lucide-users class="h-4 w-4" /></span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Triage</p>
                            <p class="text-xs text-slate-500">Unassigned recruits needing ownership.</p>
                        </div>
                    </div>
                    <a href="{{ $unassignedHref }}" class="crm-chip hover:border-sky-300 hover:bg-sky-50">Assign</a>
                </div>
                <div class="max-h-96 space-y-2 overflow-y-auto p-3">
                    @forelse ($unassignedRecruits as $person)
                        <article class="rounded-xl border border-slate-200 bg-white p-3 transition hover:border-sky-200 hover:bg-sky-50/40">
                            <a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', ['person' => $person, 'snapshot' => 'recruiting']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="text-sm font-semibold text-slate-950 hover:text-sky-700">{{ $person->full_name }}</a>
                            <p class="mt-1 truncate text-xs text-slate-500">{{ collect([$person->effectiveInterestLevel(), $person->recruitingProfile?->grade ? $person->recruitingProfile->grade.' grade' : null, $person->homeChurch?->shortened_name])->filter()->join(' / ') ?: 'No recruiting details' }}</p>
                        </article>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">No unassigned recruits.</div>
                    @endforelse
                </div>
            </section>

            <section class="crm-panel-dense overflow-hidden xl:col-span-1">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100"><x-lucide-activity class="h-4 w-4" /></span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Recent Touches</p>
                            <p class="text-xs text-slate-500">Activity on recruits assigned to you.</p>
                        </div>
                    </div>
                    <x-new-record-button :href="route('activities.create')" type="activity" variant="link" label="Log" />
                </div>
                <div class="max-h-96 space-y-2 overflow-y-auto p-3">
                    @forelse ($recentActivities as $activity)
                        @php
                            $personTarget = $activity->targets->first(fn ($target) => $target->target_type === \App\Models\Person::class)?->target;
                            $churchTarget = $activity->targets->first(fn ($target) => $target->target_type === \App\Models\Church::class)?->target;
                            $icon = $activityIcon($activity->type, $activity->category);
                        @endphp
                        <article class="rounded-xl border border-emerald-100/80 bg-white px-2.5 py-2.5 transition hover:border-emerald-200 hover:bg-emerald-50/30">
                            <div class="flex items-start gap-2.5">
                                <div class="w-16 shrink-0 rounded-lg border border-emerald-100 bg-emerald-50/60 px-1.5 py-1.5 text-center shadow-sm shadow-emerald-950/5" title="{{ optional($activity->occurred_at)->format('F j, Y g:i A') ?? 'Undated' }}">
                                    @if ($activity->occurred_at)
                                        <p class="text-[13px] font-bold uppercase leading-none tracking-tight text-emerald-950">{{ $activity->occurred_at->format('M j') }}</p>
                                        <p class="mt-1 text-[10px] font-semibold leading-none tracking-[0.12em] text-emerald-700">{{ $activity->occurred_at->format('Y') }}</p>
                                    @else
                                        <p class="text-[10px] font-semibold uppercase leading-none tracking-[0.08em] text-slate-400">Undated</p>
                                    @endif
                                    <div class="mt-1.5 flex justify-center text-emerald-700">
                                        @switch($icon)
                                            @case('phone')
                                                <x-lucide-phone class="h-3.5 w-3.5" />
                                                @break
                                            @case('mail')
                                                <x-lucide-mail class="h-3.5 w-3.5" />
                                                @break
                                            @case('message-square')
                                                <x-lucide-message-square class="h-3.5 w-3.5" />
                                                @break
                                            @case('calendar-days')
                                                <x-lucide-calendar-days class="h-3.5 w-3.5" />
                                                @break
                                            @case('users')
                                                <x-lucide-users class="h-3.5 w-3.5" />
                                                @break
                                            @case('map-pin')
                                                <x-lucide-map-pin class="h-3.5 w-3.5" />
                                                @break
                                            @case('target')
                                                <x-lucide-target class="h-3.5 w-3.5" />
                                                @break
                                            @default
                                                <x-lucide-activity class="h-3.5 w-3.5" />
                                        @endswitch
                                    </div>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('activities.show', $activity) }}" class="text-sm font-semibold leading-5 text-slate-950 hover:text-sky-700">{{ $activity->title ?: str($activity->type)->replace('_', ' ')->title() }}</a>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] font-medium leading-4 text-slate-500">
                                        <span>{{ str($activity->type)->replace('_', ' ')->title() }}</span>
                                        @if ($personTarget instanceof \App\Models\Person)
                                            <span aria-hidden="true">&middot;</span>
                                            <a href="{{ route('people.show', $personTarget) }}" hx-get="{{ route('people.drawer', ['person' => $personTarget, 'snapshot' => 'recruiting']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $personTarget->id }}" class="font-semibold text-sky-700 hover:text-sky-800">{{ $personTarget->full_name }}</a>
                                        @endif
                                        @if ($churchTarget instanceof \App\Models\Church)
                                            <span aria-hidden="true">&middot;</span><span>{{ $churchTarget->shortened_name }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">No recent activity on your assigned recruits.</div>
                    @endforelse
                </div>
            </section>

            <section class="crm-panel-dense overflow-hidden">
                <div class="flex items-center gap-2 border-b border-slate-200 bg-white px-4 py-3">
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 text-slate-600 ring-1 ring-slate-200"><x-lucide-layers class="h-4 w-4" /></span>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Quick Views</p>
                        <p class="text-xs text-slate-500">Jump into the segment with useful filters applied.</p>
                    </div>
                </div>
                <div class="grid gap-2 p-3 sm:grid-cols-2 xl:grid-cols-1">
                    <a href="{{ $assignedToMeHref }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-sky-200 hover:bg-sky-50"><span>My assigned recruits</span><span class="text-slate-400">{{ number_format($stats['assigned_to_me']) }}</span></a>
                    <a href="{{ $unassignedHref }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-sky-200 hover:bg-sky-50"><span>Unassigned recruits</span><span class="text-slate-400">{{ number_format($stats['unassigned_recruiter']) }}</span></a>
                    <a href="{{ $missingContactHref }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-rose-200 hover:bg-rose-50"><span>Missing contact</span><span class="text-slate-400">{{ number_format($stats['missing_contact']) }}</span></a>
                    <a href="{{ $appliedHref }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-emerald-200 hover:bg-emerald-50"><span>Applications</span><span class="text-slate-400">{{ number_format($stats['applied']) }}</span></a>
                    <a href="{{ $allProspectsHref }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-cyan-200 hover:bg-cyan-50"><span>All prospects</span><span class="text-slate-400">{{ number_format($stats['active_recruits']) }}</span></a>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
