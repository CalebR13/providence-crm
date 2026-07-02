@php
    $fullAddress = collect([
        $person->address_street,
        collect([$person->address_city, $person->address_state, $person->address_zip])->filter()->join(', '),
    ])->filter()->join("\n");
    $initials = strtoupper(substr($person->first_name ?: 'P', 0, 1).substr($person->last_name ?: '', 0, 1));
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl" data-drawer-key="people:{{ $person->id }}">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div class="flex min-w-0 items-start gap-3">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-slate-950 text-sm font-bold text-white">{{ $initials }}</div>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Person</p>
                    <h3 class="truncate text-xl font-semibold text-slate-950">{{ $person->full_name }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ collect($person->roles)->join(', ') ?: ($person->ministry_role_label ?: 'No roles assigned') }}</p>
                </div>
            </div>
            <button type="button" class="crm-toolbar-button" onclick="window.crmDrawers?.closeRecordDrawer()">Esc</button>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('people.edit', $person) }}" hx-get="{{ route('people.drawer.edit', $person) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary">Edit</a>
            <a href="{{ route('people.show', $person) }}" class="crm-button-secondary">Open full record</a>
        </div>
    </div>

    <div class="space-y-5 p-5 text-sm text-slate-700">
        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="crm-muted">Email</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ $person->email ?: 'No email' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Phone</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ $person->phone ?: 'No phone' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Gender</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ $person->gender ? str($person->gender)->title() : 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Birthday</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ optional($person->birthday)->format('M j, Y') ?: 'N/A' }}</p>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 p-4">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Church Relationships</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="crm-muted">Home Church</p>
                    @if ($person->homeChurch)
                        <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="mt-1 block font-semibold text-sky-700">{{ $person->homeChurch->display_name }}</a>
                        <p class="mt-1 text-xs text-slate-500">{{ collect([$person->homeChurch->pastor ? 'Pastor '.$person->homeChurch->pastor : null, collect([$person->homeChurch->address_city, $person->homeChurch->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                    @else
                        <p class="mt-1 font-semibold text-slate-950">Unassigned</p>
                    @endif
                </div>
                <div>
                    <p class="crm-muted">Recruited Church</p>
                    @if ($person->recruitedChurch)
                        <a href="{{ route('churches.show', $person->recruitedChurch) }}" hx-get="{{ route('churches.drawer', $person->recruitedChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->recruitedChurch->id }}" class="mt-1 block font-semibold text-sky-700">{{ $person->recruitedChurch->display_name }}</a>
                        <p class="mt-1 text-xs text-slate-500">{{ collect([$person->recruitedChurch->pastor ? 'Pastor '.$person->recruitedChurch->pastor : null, collect([$person->recruitedChurch->address_city, $person->recruitedChurch->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                    @else
                        <p class="mt-1 font-semibold text-slate-950">Unassigned</p>
                    @endif
                </div>
                @if ($person->spouse || $person->spouse_name_unlisted)
                    <div class="sm:col-span-2">
                        <p class="crm-muted">Spouse</p>
                        @if ($person->spouse)
                            <a href="{{ route('people.show', $person->spouse) }}" hx-get="{{ route('people.drawer', $person->spouse) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->spouse->id }}" class="mt-1 block font-semibold text-sky-700">{{ $person->spouse->full_name }}</a>
                        @else
                            <p class="mt-1 font-semibold text-slate-950">{{ $person->spouse_name_unlisted }}</p>
                        @endif
                    </div>
                @endif
            </div>
        </section>

        @if ($person->showsRecruitingProfile() || $person->showsAcademicProfile())
            <section class="rounded-2xl border border-slate-200 p-4">
                <div class="flex items-start justify-between gap-4">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Recruiting And Academic Profiles</p>
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">{{ optional($person->last_activity_date)->format('M j, Y') ?: 'No activity' }}</p>
                </div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <p class="crm-muted">Status</p>
                        <p class="mt-1 font-semibold text-slate-950">{{ $person->relationship_status ? str($person->relationship_status)->replace('_', ' ')->title() : 'N/A' }}</p>
                    </div>
                    <div>
                        <p class="crm-muted">Interest</p>
                        <p class="mt-1 font-semibold text-slate-950">{{ $person->interest_level ?: App\Models\Person::interestLevelFromStage($person->recruitingProfile?->engagement_stage) ?: 'N/A' }}</p>
                    </div>
                    <div>
                        <p class="crm-muted">HS Grad</p>
                        <p class="mt-1 font-semibold text-slate-950">{{ $person->hs_grad_year ?: $person->recruitingProfile?->hs_grad_year ?: 'N/A' }}</p>
                    </div>
                    <div>
                        <p class="crm-muted">PBC Grad</p>
                        <p class="mt-1 font-semibold text-slate-950">{{ $person->pbc_grad_year ?: $person->academicProfile?->pbc_grad_year ?: 'N/A' }}</p>
                    </div>
                    <div>
                        <p class="crm-muted">Origin</p>
                        <p class="mt-1 font-semibold text-slate-950">{{ ($person->origin ?: $person->recruitingProfile?->origin) ? str($person->origin ?: $person->recruitingProfile?->origin)->replace('_', ' ')->title() : 'N/A' }}</p>
                    </div>
                    <div>
                        <p class="crm-muted">Major studied</p>
                        <p class="mt-1 font-semibold text-slate-950">{{ $person->major_studied ?: 'N/A' }}</p>
                    </div>
                    @if (collect($person->majors_of_interest ?: $person->recruitingProfile?->majors_of_interest)->filter()->isNotEmpty())
                        <div class="sm:col-span-2">
                            <p class="crm-muted">Majors of interest</p>
                            <p class="mt-1 font-semibold text-slate-950">{{ collect($person->majors_of_interest ?: $person->recruitingProfile?->majors_of_interest)->join(', ') }}</p>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="crm-muted">Address</p>
                    <p class="mt-1 whitespace-pre-line font-semibold text-slate-950">{{ $fullAddress ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Updated</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ optional($person->updated_at)->format('M j, Y') ?: 'N/A' }}</p>
                </div>
                @if ($person->notes)
                    <div class="sm:col-span-2">
                        <p class="crm-muted">Notes</p>
                        <p class="mt-1 whitespace-pre-line text-slate-700">{{ $person->notes }}</p>
                    </div>
                @endif
            </div>
        </section>
    </div>
</aside>
