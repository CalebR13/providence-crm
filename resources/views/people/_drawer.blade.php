@php
    $campaignEnrollmentCampaigns ??= collect();
    $campaignEnrollmentCallers ??= collect();
    $fullAddress = collect([
        $person->address_street,
        collect([$person->address_city, $person->address_state, $person->address_zip])->filter()->join(', '),
    ])->filter()->join("\n");
    $activeTags = $person->tags->filter->isActive()->values();
    $inactiveTags = $person->tags->reject->isActive()->values();
    $profileSummaries = collect($person->profileSummaries(auth()->user()));
    $currentUser = auth()->user();
    $canViewRecruiting = $currentUser?->canAccessSegment('recruiting');
    $canViewAcademic = $currentUser?->canAccessSegment('academic');
    $canViewMinistry = $currentUser?->canAccessSegment('ministry');
    $canViewGuestSpeakers = $currentUser?->canAccessSegment('guest_speakers');
    $visibleMinistryRoleLabel = $canViewMinistry ? $person->ministry_role_label : null;
    $roleSummary = $profileSummaries->pluck('label')->join(', ') ?: 'No visible profiles assigned';
    $homeChurchLocation = $person->homeChurch ? collect([$person->homeChurch->address_city, $person->homeChurch->address_state])->filter()->join(', ') : null;
    $currentAffiliation = $person->currentPrimaryAffiliation();
    $currentAffiliationTenure = $currentAffiliation?->tenureLabel();
    $timelineItems = collect($timelineItems ?? []);
    $recentActivityItems = $timelineItems->whereIn('type', ['activity', 'event_status', 'speaker'])->take(6)->values();
    $headerLastActivity = $recentActivityItems->first();
    $headerLastActivityDate = $headerLastActivity ? collect([$headerLastActivity['occurred_at_date'] ?? null, $headerLastActivity['occurred_at_year'] ?? null])->filter()->join(', ') : null;
    $headerLastActivityLabel = $headerLastActivity
        ? collect([$headerLastActivity['activity_label'] ?? $headerLastActivity['label'] ?? null, $headerLastActivityDate])->filter()->join(' · ')
        : (optional($person->last_engagement_at)->format('M j, Y') ?: null);
    $noteItems = $timelineItems->where('type', 'note')->take(4)->values();
    $profileSnapshots = collect([
        'recruiting' => [
            'label' => 'Recruiting Snapshot',
            'description' => 'Current recruiting signals for quick decisions.',
            'visible' => $canViewRecruiting && $person->showsRecruitingProfile(),
        ],
        'academic' => [
            'label' => 'Academic Snapshot',
            'description' => 'Current student and academic profile details.',
            'visible' => $canViewAcademic && $person->showsAcademicProfile(),
        ],
        'ministry' => [
            'label' => 'Ministry Snapshot',
            'description' => 'Current ministry profile details.',
            'visible' => $canViewMinistry && $person->showsMinistryProfile(),
        ],
        'guest-speaker' => [
            'label' => 'Guest Speaker Snapshot',
            'description' => 'Current guest speaker profile details.',
            'visible' => $canViewGuestSpeakers && (bool) $person->guestSpeakerProfile,
        ],
    ])->filter(fn (array $snapshot) => $snapshot['visible']);
    $requestedSnapshot = $drawerSnapshot ?? null;
    $selectedSnapshotKey = $profileSnapshots->has($requestedSnapshot) ? $requestedSnapshot : $profileSnapshots->keys()->first();
    $selectedSnapshot = $selectedSnapshotKey ? $profileSnapshots->get($selectedSnapshotKey) : null;
    $hasProfileSnapshot = $selectedSnapshot !== null;
    $headerBadgeKey = $selectedSnapshotKey ?: ($visibleMinistryRoleLabel ? 'ministry' : null);
    $headerTagLimit = 4;
    $headerTags = $activeTags->take($headerTagLimit);
    $remainingHeaderTagCount = max(0, $activeTags->count() - $headerTags->count());
    $contactMethods = collect([
        $person->email ? 'Email' : null,
        $person->phone ? 'Phone' : null,
    ])->filter()->values();
    $contactSummary = $contactMethods->isNotEmpty() ? $contactMethods->join(' + ') : 'Missing email and phone';
    $hasActiveRecruitingProfile = $person->hasActiveRecruitingProfile();
    $isAppliedRecruitingProfile = $person->effectiveRecruitingEngagementStage() === 'applied';
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl" data-drawer-key="people:{{ $person->id }}">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 shadow-sm shadow-slate-950/5 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div class="flex min-w-0 flex-1 items-start gap-3">
                <div @class([
                    'flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl ring-1 shadow-sm',
                    'bg-cyan-50 text-cyan-700 ring-cyan-100 shadow-cyan-950/5' => $headerBadgeKey === 'recruiting',
                    'bg-violet-50 text-violet-700 ring-violet-100 shadow-violet-950/5' => $headerBadgeKey === 'academic',
                    'bg-emerald-50 text-emerald-700 ring-emerald-100 shadow-emerald-950/5' => $headerBadgeKey === 'ministry',
                    'bg-amber-50 text-amber-700 ring-amber-100 shadow-amber-950/5' => $headerBadgeKey === 'guest-speaker',
                    'bg-slate-100 text-slate-600 ring-slate-200 shadow-slate-950/5' => ! $headerBadgeKey,
                ])>
                    @if ($headerBadgeKey === 'academic')
                        <x-lucide-graduation-cap class="h-5 w-5" />
                    @elseif ($headerBadgeKey === 'ministry')
                        <x-lucide-church class="h-5 w-5" />
                    @elseif ($headerBadgeKey === 'guest-speaker')
                        <x-lucide-mic class="h-5 w-5" />
                    @elseif ($headerBadgeKey === 'recruiting')
                        <x-lucide-target class="h-5 w-5" />
                    @else
                        <x-lucide-user class="h-5 w-5" />
                    @endif
                </div>
                <div class="min-w-0">
                    <div class="min-w-0">
                        <h3 class="truncate text-xl font-semibold text-slate-950">{{ $person->full_name }}</h3>
                    </div>
                    @if ($person->legal_first_name)
                        <p class="mt-1 truncate text-sm text-slate-500">Legal name: {{ $person->legal_full_name }}</p>
                    @endif
                    @if ($person->maiden_name)
                        <p class="mt-1 truncate text-sm text-slate-500">Maiden name: {{ $person->maiden_name }}</p>
                    @endif
                    <div class="mt-1.5 flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1 text-sm text-slate-600">
                        @if ($visibleMinistryRoleLabel)
                            <span class="font-semibold text-slate-900">{{ $visibleMinistryRoleLabel }}</span>
                        @endif
                        @if ($person->homeChurch)
                            <span>{{ $visibleMinistryRoleLabel ? 'at' : 'Church' }}</span>
                            <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="truncate font-semibold text-sky-700 hover:text-sky-800">{{ $person->homeChurch->display_name }}</a>
                        @elseif ($visibleMinistryRoleLabel)
                            <span class="text-slate-500">No church linked</span>
                        @else
                            <span class="text-slate-500">{{ $roleSummary }}</span>
                        @endif
                    </div>
                    @if ($profileSummaries->isNotEmpty() || $headerTags->isNotEmpty())
                        <div class="mt-3 flex flex-wrap gap-1.5">
                            @foreach ($profileSummaries as $summary)
                                <span @class([
                                    'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1',
                                    'bg-cyan-50 text-cyan-800 ring-cyan-200' => $summary['tone'] === 'recruiting',
                                    'bg-emerald-50 text-emerald-800 ring-emerald-200' => $summary['tone'] === 'ministry',
                                    'bg-violet-50 text-violet-800 ring-violet-200' => $summary['tone'] === 'academic',
                                    'bg-amber-50 text-amber-800 ring-amber-200' => $summary['tone'] === 'speaker',
                                    'bg-slate-100 text-slate-700 ring-slate-200' => ! in_array($summary['tone'], ['recruiting', 'ministry', 'academic', 'speaker'], true),
                                ])>{{ collect([$summary['label'], $summary['detail']])->filter()->join(': ') }}</span>
                            @endforeach
                            @foreach ($headerTags as $tag)
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-slate-200">{{ $tag->name }}</span>
                            @endforeach
                            @if ($remainingHeaderTagCount > 0)
                                <span class="inline-flex items-center rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-slate-500 ring-1 ring-slate-200">+{{ $remainingHeaderTagCount }} tags</span>
                            @endif
                        </div>
                    @endif
                    <div class="mt-2 flex items-center gap-1.5 text-xs text-slate-500">
                        <x-lucide-activity class="h-3.5 w-3.5 text-slate-400" />
                        <span class="font-semibold uppercase tracking-[0.12em] text-slate-400">Last activity</span>
                        <span>{{ $headerLastActivityLabel ?: 'No recorded activity' }}</span>
                    </div>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-1.5">
                <a href="{{ route('people.show', $person) }}" class="crm-drawer-icon-button" aria-label="Open full profile" title="Full profile">
                    <x-lucide-external-link class="h-4 w-4" />
                </a>
                <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>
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

            <div class="mt-4 grid gap-2.5 sm:grid-cols-2">
                @include('people._drawer-field', ['person' => $person, 'field' => 'email'])
                @include('people._drawer-field', ['person' => $person, 'field' => 'phone'])
                @include('people._drawer-field', ['person' => $person, 'field' => 'birthday'])
                @include('people._drawer-field', ['person' => $person, 'field' => 'address'])
            </div>
        </section>

        @include('people._drawer-church-card', ['person' => $person])

        @if ($hasProfileSnapshot)
            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5" x-data="{ actionsOpen: false, acceptApplicationOpen: false, deactivateRecruitOpen: false, deactivateAcademicOpen: false }" @keydown.escape.window="actionsOpen = false">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-center gap-2">
                        <span @class([
                            'inline-flex h-9 w-9 items-center justify-center rounded-xl ring-1',
                            'bg-cyan-50 text-cyan-700 ring-cyan-100' => $selectedSnapshotKey === 'recruiting',
                            'bg-violet-50 text-violet-700 ring-violet-100' => $selectedSnapshotKey === 'academic',
                            'bg-emerald-50 text-emerald-700 ring-emerald-100' => $selectedSnapshotKey === 'ministry',
                            'bg-amber-50 text-amber-700 ring-amber-100' => $selectedSnapshotKey === 'guest-speaker',
                        ])>
                            @if ($selectedSnapshotKey === 'academic')
                                <x-lucide-graduation-cap class="h-4 w-4" />
                            @elseif ($selectedSnapshotKey === 'ministry')
                                <x-lucide-church class="h-4 w-4" />
                            @elseif ($selectedSnapshotKey === 'guest-speaker')
                                <x-lucide-mic class="h-4 w-4" />
                            @else
                                <x-lucide-target class="h-4 w-4" />
                            @endif
                        </span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">{{ $selectedSnapshot['label'] }}</p>
                            <p class="text-xs text-slate-500">{{ $selectedSnapshot['description'] }}</p>
                        </div>
                    </div>

                    @if ($canViewRecruiting && $selectedSnapshotKey === 'recruiting' && $hasActiveRecruitingProfile)
                        <div class="relative self-start" @click.outside="actionsOpen = false">
                            <button type="button" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 shadow-sm shadow-slate-950/5 transition hover:border-sky-200 hover:bg-sky-50 hover:text-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-200" @click="actionsOpen = ! actionsOpen" :aria-expanded="actionsOpen.toString()" aria-haspopup="menu">
                                <x-lucide-more-horizontal class="h-4 w-4" />
                                <span>Recruiting Actions</span>
                            </button>

                            <div x-show="actionsOpen" x-transition class="crm-popover right-0 z-50 w-72 p-1" style="display: none;" role="menu">
                                <button type="button" class="flex w-full items-start gap-3 rounded-lg px-3 py-3 text-left transition hover:bg-sky-50 focus:bg-sky-50 focus:outline-none" role="menuitem" @click="actionsOpen = false; acceptApplicationOpen = true">
                                    <span @class([
                                        'inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ring-1',
                                        'bg-sky-600 text-white ring-sky-600' => $isAppliedRecruitingProfile,
                                        'bg-sky-50 text-sky-700 ring-sky-100' => ! $isAppliedRecruitingProfile,
                                    ])><x-lucide-check-circle class="h-5 w-5" /></span>
                                    <span>
                                        <span class="block text-sm font-semibold text-slate-950">Accept Application</span>
                                        <span class="mt-0.5 block text-xs leading-5 text-slate-500">Move to academic onboarding.</span>
                                    </span>
                                </button>

                                <button type="button" class="flex w-full items-start gap-3 rounded-lg px-3 py-3 text-left transition hover:bg-red-50 focus:bg-red-50 focus:outline-none" role="menuitem" @click="actionsOpen = false; deactivateRecruitOpen = true">
                                    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700 ring-1 ring-red-100"><x-lucide-user-x class="h-5 w-5" /></span>
                                    <span>
                                        <span class="block text-sm font-semibold text-slate-950">Deactivate Recruit</span>
                                        <span class="mt-0.5 block text-xs leading-5 text-slate-500">Remove from active recruiting.</span>
                                    </span>
                                </button>
                            </div>
                        </div>
                    @elseif ($canViewAcademic && $selectedSnapshotKey === 'academic' && $person->hasActiveAcademicProfile())
                        <div class="relative self-start" @click.outside="actionsOpen = false">
                            <button type="button" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 shadow-sm shadow-slate-950/5 transition hover:border-violet-200 hover:bg-violet-50 hover:text-violet-700 focus:outline-none focus:ring-2 focus:ring-violet-200" @click="actionsOpen = ! actionsOpen" :aria-expanded="actionsOpen.toString()" aria-haspopup="menu">
                                <x-lucide-more-horizontal class="h-4 w-4" />
                                <span>Academic Actions</span>
                            </button>

                            <div x-show="actionsOpen" x-transition class="crm-popover right-0 z-50 w-72 p-1" style="display: none;" role="menu">
                                <button type="button" class="flex w-full items-start gap-3 rounded-lg px-3 py-3 text-left transition hover:bg-red-50 focus:bg-red-50 focus:outline-none" role="menuitem" @click="actionsOpen = false; deactivateAcademicOpen = true">
                                    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700 ring-1 ring-red-100"><x-lucide-user-x class="h-5 w-5" /></span>
                                    <span>
                                        <span class="block text-sm font-semibold text-slate-950">Deactivate Academic Profile</span>
                                        <span class="mt-0.5 block text-xs leading-5 text-slate-500">Remove from active academic tracking.</span>
                                    </span>
                                </button>
                            </div>
                        </div>
                    @endif
                </div>

                @if ($selectedSnapshotKey === 'recruiting')
                    <div class="mt-4 border-t border-slate-100 pt-4">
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
                            @include('people._drawer-recruiting-field', ['person' => $person, 'field' => 'recruiting_stage'])
                            @include('people._drawer-recruiting-field', ['person' => $person, 'field' => 'recruiter'])
                            @include('people._drawer-recruiting-field', ['person' => $person, 'field' => 'hs_grad_year'])
                            @include('people._drawer-recruiting-field', ['person' => $person, 'field' => 'origin'])
                            @include('people._drawer-recruiting-field', ['person' => $person, 'field' => 'majors_of_interest'])
                        </div>
                        @include('people._drawer-recruiting-tags-card', ['person' => $person])

                        @if ($hasActiveRecruitingProfile)
                            <template x-teleport="body">
                            <div x-show="acceptApplicationOpen" x-transition.opacity class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/30 p-4" style="display: none;" @click.self="acceptApplicationOpen = false">
                                <div class="w-full max-w-md rounded-2xl border border-sky-200 bg-white p-5 text-sm text-slate-700 shadow-2xl shadow-slate-950/20">
                                    <form method="POST" action="{{ route('people.drawer.recruiting.accept-application', $person) }}" hx-post="{{ route('people.drawer.recruiting.accept-application', $person) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="space-y-4">
                                        @csrf
                                        <div class="flex items-start gap-3">
                                            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-sky-50 text-sky-700 ring-1 ring-sky-100"><x-lucide-graduation-cap class="h-5 w-5" /></span>
                                            <div>
                                                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Accept Application</p>
                                                <h4 class="mt-1 text-lg font-semibold text-slate-950">Move {{ $person->full_name }} to Academic Onboarding?</h4>
                                            </div>
                                        </div>

                                        <div class="rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600 ring-1 ring-slate-200">
                                            <p class="font-semibold text-slate-900">This will happen immediately:</p>
                                            <ul class="mt-2 space-y-1">
                                                <li>They will be removed from active Recruiting.</li>
                                                <li>The recruiting profile will be marked inactive with reason <span class="font-semibold text-slate-900">Moved to Academic</span>.</li>
                                                <li>An Academic Profile will be created if needed.</li>
                                                <li>The academic status will be set to <span class="font-semibold text-slate-900">Onboarding</span>.</li>
                                            </ul>
                                        </div>

                                        <div class="flex items-center justify-end gap-2">
                                            <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800" @click="acceptApplicationOpen = false">Cancel</button>
                                            <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-sky-600 px-3 py-2 text-xs font-semibold text-white shadow-sm shadow-sky-950/10 transition hover:bg-sky-700"><x-lucide-check-circle class="h-4 w-4" />Accept Application</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            </template>

                            <template x-teleport="body">
                            <div x-show="deactivateRecruitOpen" x-transition.opacity class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/30 p-4" style="display: none;" @click.self="deactivateRecruitOpen = false">
                                <div class="w-full max-w-md rounded-2xl border border-red-200 bg-white p-5 text-sm text-slate-700 shadow-2xl shadow-slate-950/20">
                                    <form method="POST" action="{{ route('people.drawer.recruiting.deactivate', $person) }}" hx-post="{{ route('people.drawer.recruiting.deactivate', $person) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="space-y-4" x-data="{ inactiveReason: '' }" @submit="if (inactiveReason === @js(App\Models\RecruitingProfile::DELETE_PROFILE_REASON) && !confirm('This will permanently delete the recruiting profile and its recruiting details. Continue?')) $event.preventDefault()">
                                        @csrf
                                        <div class="flex items-start gap-3">
                                            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-red-50 text-red-700 ring-1 ring-red-100"><x-lucide-user-x class="h-5 w-5" /></span>
                                            <div>
                                                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-red-600">Deactivate Recruit</p>
                                                <h4 class="mt-1 text-lg font-semibold text-slate-950">Remove {{ $person->full_name }} from active Recruiting?</h4>
                                            </div>
                                        </div>

                                        <div class="rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600 ring-1 ring-slate-200">
                                            <p class="font-semibold text-slate-900">This will happen immediately:</p>
                                            <ul class="mt-2 space-y-1">
                                                <li>They will no longer appear in the Recruiting segment.</li>
                                                <li>The recruiting profile will be kept for historical context.</li>
                                                <li>No Academic Profile will be created.</li>
                                                <li>The selected inactive reason will be saved on the recruiting profile.</li>
                                            </ul>
                                        </div>

                                        <label class="block">
                                            <span class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Inactive reason</span>
                                            <select name="inactive_reason" x-model="inactiveReason" class="crm-select-dense mt-1" required>
                                                <option value="" disabled selected>Choose a reason</option>
                                                @foreach (App\Models\RecruitingProfile::INACTIVE_REASONS as $reason => $label)
                                                    <option value="{{ $reason }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </label>

                                        <div x-show="inactiveReason === @js(App\Models\RecruitingProfile::DELETE_PROFILE_REASON)" x-transition class="rounded-xl border border-red-200 bg-red-50 p-3 text-xs leading-5 text-red-800" style="display: none;">
                                            <p class="font-semibold text-red-950">This permanently deletes the recruiting profile.</p>
                                            <p class="mt-1">Use this only if {{ $person->full_name }} never should have been considered a recruit. Recruiting history stored on the profile will not be kept.</p>
                                        </div>

                                        <div class="flex items-center justify-end gap-2">
                                            <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800" @click="deactivateRecruitOpen = false">Cancel</button>
                                            <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white shadow-sm shadow-red-950/10 transition hover:bg-red-700"><x-lucide-user-x class="h-4 w-4" />Deactivate Recruit</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            </template>
                        @endif
                    </div>
                @endif

                @if ($selectedSnapshotKey === 'academic')
                    <div class="mt-4 border-t border-slate-100 pt-4">
                        <div class="grid gap-3 sm:grid-cols-2">
                            @if ($person->academicProfile?->inactive_at)
                                <div>
                                    <p class="crm-muted">Academic state</p>
                                    <p class="mt-1 font-semibold text-slate-950">Inactive</p>
                                    @if ($person->academicProfile->inactive_reason)
                                        <p class="mt-0.5 text-xs text-slate-500">{{ App\Models\AcademicProfile::INACTIVE_REASONS[$person->academicProfile->inactive_reason] ?? str($person->academicProfile->inactive_reason)->replace('_', ' ')->title() }}</p>
                                    @endif
                                </div>
                            @endif
                            <div>
                                <p class="crm-muted">Student status</p>
                                <p class="mt-1 font-semibold text-slate-950">{{ App\Models\Person::studentStatusLabel($person->effectiveStudentStatus()) }}</p>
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

                    @if ($person->hasActiveAcademicProfile())
                        <template x-teleport="body">
                        <div x-show="deactivateAcademicOpen" x-transition.opacity class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/30 p-4" style="display: none;" @click.self="deactivateAcademicOpen = false">
                            <div class="w-full max-w-md rounded-2xl border border-red-200 bg-white p-5 text-sm text-slate-700 shadow-2xl shadow-slate-950/20">
                                <form method="POST" action="{{ route('people.drawer.academic.deactivate', $person) }}" hx-post="{{ route('people.drawer.academic.deactivate', $person) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="space-y-4">
                                    @csrf
                                    <div class="flex items-start gap-3">
                                        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-red-50 text-red-700 ring-1 ring-red-100"><x-lucide-user-x class="h-5 w-5" /></span>
                                        <div>
                                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-red-600">Deactivate Academic Profile</p>
                                            <h4 class="mt-1 text-lg font-semibold text-slate-950">Remove {{ $person->full_name }} from active Academic?</h4>
                                        </div>
                                    </div>

                                    <div class="rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600 ring-1 ring-slate-200">
                                        <p class="font-semibold text-slate-900">This will happen immediately:</p>
                                        <ul class="mt-2 space-y-1">
                                            <li>They will no longer appear in the Academic segment.</li>
                                            <li>The academic profile will be kept for historical context.</li>
                                            <li>The selected inactive reason will be saved on the academic profile.</li>
                                            <li>An optional note will be added to their timeline.</li>
                                        </ul>
                                    </div>

                                    <label class="block">
                                        <span class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Inactive reason</span>
                                        <select name="inactive_reason" class="crm-select-dense mt-1" required>
                                            <option value="" disabled selected>Choose a reason</option>
                                            @foreach (App\Models\AcademicProfile::INACTIVE_REASONS as $reason => $label)
                                                <option value="{{ $reason }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>

                                    <label class="block">
                                        <span class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Note</span>
                                        <textarea name="note" class="mt-1 min-h-28 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500" placeholder="Optional note"></textarea>
                                    </label>

                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800" @click="deactivateAcademicOpen = false">Cancel</button>
                                        <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white shadow-sm shadow-red-950/10 transition hover:bg-red-700"><x-lucide-user-x class="h-4 w-4" />Deactivate Academic</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        </template>
                    @endif
                @endif

                @if ($selectedSnapshotKey === 'ministry')
                    <div class="mt-4 border-t border-slate-100 pt-4">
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
                            @if ($person->homeChurch)
                                <div class="sm:col-span-2">
                                    <p class="crm-muted">Church</p>
                                    <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="mt-1 block font-semibold text-sky-700 hover:text-sky-800">{{ $person->homeChurch->display_name }}</a>
                                    @if ($person->homeChurch->seniorPastor || $homeChurchLocation)
                                        <p class="mt-0.5 text-xs text-slate-500">{{ collect([$person->homeChurch->seniorPastor ? 'Pastor '.$person->homeChurch->seniorPastor->full_name : null, $homeChurchLocation])->filter()->join(' · ') }}</p>
                                    @endif
                                    @if ($currentAffiliation?->started_at)
                                        <p class="mt-1 text-xs font-semibold text-emerald-700">Since {{ $currentAffiliation->started_at_label }}{{ $currentAffiliationTenure ? ' · '.$currentAffiliationTenure : '' }}</p>
                                    @endif
                                </div>
                            @endif
                            <div>
                                <p class="crm-muted">Contact readiness</p>
                                <p @class(['mt-1 font-semibold', 'text-slate-950' => $contactMethods->isNotEmpty(), 'text-rose-700' => $contactMethods->isEmpty()])>{{ $contactSummary }}</p>
                            </div>
                            <div>
                                <p class="crm-muted">Active tags</p>
                                <p class="mt-1 font-semibold text-slate-950">{{ $activeTags->isNotEmpty() ? $activeTags->take(3)->pluck('name')->join(', ') : 'No active tags' }}{{ $activeTags->count() > 3 ? ' +'.($activeTags->count() - 3).' more' : '' }}</p>
                            </div>
                        </div>
                    </div>
                @endif

                @if ($selectedSnapshotKey === 'guest-speaker')
                    <div class="mt-4 border-t border-slate-100 pt-4">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <p class="crm-muted">Status</p>
                                <p class="mt-1 font-semibold text-slate-950">Guest speaker profile on file</p>
                            </div>
                            @if ($person->guestSpeakerProfile?->shirt_size)
                                <div>
                                    <p class="crm-muted">Shirt size</p>
                                    <p class="mt-1 font-semibold text-slate-950">{{ $person->guestSpeakerProfile->shirt_size }}</p>
                                </div>
                            @endif
                            @if ($person->guestSpeakerProfile?->snack_preferences)
                                <div class="sm:col-span-2">
                                    <p class="crm-muted">Snack preferences</p>
                                    <p class="mt-1 font-semibold text-slate-950">{{ $person->guestSpeakerProfile->snack_preferences }}</p>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            </section>
        @endif

        @if ($campaignEnrollmentCampaigns->isNotEmpty() || $person->campaignMembers->whereNull('inactive_at')->isNotEmpty())
            @include('people._drawer-campaigns-card')
        @endif

        @include('people._drawer-recent-activity-card', [
            'person' => $person,
            'recentActivityItems' => $recentActivityItems,
        ])

        @include('people._drawer-notes-card', [
            'person' => $person,
            'noteItems' => $noteItems,
        ])

        @include('people._drawer-tags-card', ['person' => $person])
    </div>
</aside>
<div id="person-drawer-modal"></div>
