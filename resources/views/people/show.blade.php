@php
    $profileSummaries = collect($person->profileSummaries(auth()->user()));
    $currentUser = auth()->user();
    $canViewRecruiting = $currentUser?->canAccessSegment('recruiting');
    $canViewAcademic = $currentUser?->canAccessSegment('academic');
    $canViewMinistry = $currentUser?->canAccessSegment('ministry');
    $canViewGuestSpeakers = $currentUser?->canAccessSegment('guest_speakers');
    $activeTags = $person->tags->filter->isActive()->values();
    $roleSummary = $profileSummaries->pluck('label')->join(', ') ?: 'No visible profiles assigned';
    $recentActivityItems = collect($recentActivityItems ?? []);
    $noteItems = collect($noteItems ?? []);
    $headerLastActivity = $recentActivityItems->first();
    $headerLastActivityDate = $headerLastActivity ? collect([$headerLastActivity['occurred_at_date'] ?? null, $headerLastActivity['occurred_at_year'] ?? null])->filter()->join(', ') : null;
    $headerLastActivityLabel = $headerLastActivity
        ? collect([$headerLastActivity['activity_label'] ?? $headerLastActivity['label'] ?? null, $headerLastActivityDate])->filter()->join(' · ')
        : (optional($person->last_engagement_at)->format('M j, Y') ?: null);
    $headerBadgeKey = ($canViewRecruiting && $person->hasActiveRecruitingProfile())
        ? 'recruiting'
        : (($canViewAcademic && $person->showsAcademicProfile()) ? 'academic' : (($canViewMinistry && $person->showsMinistryProfile()) ? 'ministry' : (($canViewGuestSpeakers && $person->guestSpeakerProfile) ? 'guest-speaker' : null)));
    $contactMethods = collect([$person->email ? 'Email' : null, $person->phone ? 'Phone' : null])->filter();
    $missingContact = blank($person->email) || blank($person->phone);
    $churchAffiliationHistory = $canViewMinistry ? $person->churchAffiliationHistory() : collect();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex min-w-0 items-start gap-3">
                <span @class([
                    'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl ring-1',
                    'bg-cyan-400/15 text-cyan-100 ring-cyan-300/30' => $headerBadgeKey === 'recruiting',
                    'bg-violet-400/15 text-violet-100 ring-violet-300/30' => $headerBadgeKey === 'academic',
                    'bg-emerald-400/15 text-emerald-100 ring-emerald-300/30' => $headerBadgeKey === 'ministry',
                    'bg-amber-400/15 text-amber-100 ring-amber-300/30' => $headerBadgeKey === 'guest-speaker',
                    'bg-white/10 text-slate-200 ring-white/15' => ! $headerBadgeKey,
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
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.22em] text-cyan-100/70">Person Profile</p>
                    <h2 class="mt-1 truncate text-2xl font-semibold text-white">{{ $person->full_name }}</h2>
                    <p class="mt-1 truncate text-sm text-slate-300">{{ $roleSummary }}</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                @can(App\Support\PermissionCatalog::PEOPLE_EDIT)
                <button type="button" hx-get="{{ route('people.activities.modal.create', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="crm-button-secondary gap-2 bg-white/10 text-white hover:bg-white/15"><x-lucide-calendar-plus class="h-4 w-4" />Log Activity</button>
                <button type="button" hx-get="{{ route('people.notes.modal.create', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="crm-button-secondary gap-2 bg-white/10 text-white hover:bg-white/15"><x-lucide-file-plus class="h-4 w-4" />Add Note</button>
                @endcan
                @can(App\Support\PermissionCatalog::PEOPLE_DELETE)
                <form method="POST" action="{{ route('people.destroy', $person) }}" onsubmit="return confirm('Delete this person?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary gap-2 bg-white/10 text-white hover:bg-red-500/80"><x-lucide-trash-2 class="h-4 w-4" />Delete</button>
                </form>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="crm-shell space-y-4">
        <x-flash-message />

        <section class="crm-panel-dense overflow-hidden">
            <div class="grid gap-0 xl:grid-cols-[minmax(0,1.35fr)_minmax(22rem,0.65fr)]">
                <div class="p-4 sm:p-5">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0 w-full">
                            <div class="flex flex-wrap items-center gap-2">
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
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">No profiles yet</span>
                                @endforelse
                                @if ($missingContact)
                                    <span class="rounded-full bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 ring-1 ring-rose-100">{{ blank($person->email) && blank($person->phone) ? 'Missing contact' : (blank($person->email) ? 'Missing email' : 'Missing phone') }}</span>
                                @endif
                            </div>

                            <div class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                <div class="sm:col-span-2">@include('people.profile._field', ['person' => $person, 'field' => 'name'])</div>
                                @include('people.profile._field', ['person' => $person, 'field' => 'legal_first_name'])
                                @include('people.profile._field', ['person' => $person, 'field' => 'maiden_name'])
                                @include('people.profile._field', ['person' => $person, 'field' => 'gender'])
                                @include('people.profile._field', ['person' => $person, 'field' => 'birthday'])
                                @include('people.profile._field', ['person' => $person, 'field' => 'email'])
                                <div class="sm:col-span-2">@include('people.profile._field', ['person' => $person, 'field' => 'phone'])</div>
                                <div class="sm:col-span-2">@include('people.profile._field', ['person' => $person, 'field' => 'address'])</div>
                            </div>
                        </div>
                    </div>
                </div>

                <aside class="border-t border-slate-200 bg-slate-50/70 p-4 sm:p-5 xl:border-l xl:border-t-0">
                    <div class="space-y-3">
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-sky-50 text-sky-700 ring-1 ring-sky-100"><x-lucide-activity class="h-4 w-4" /></span>
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Pulse</p>
                                    <p class="text-xs text-slate-500">Last known movement.</p>
                                </div>
                            </div>
                            <p class="mt-3 text-sm font-semibold text-slate-950">{{ $headerLastActivityLabel ?: 'No recorded activity' }}</p>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                <span class="crm-chip">{{ $contactMethods->isNotEmpty() ? $contactMethods->join(' + ') : 'No contact methods' }}</span>
                                <span class="crm-chip">{{ $activeTags->count() }} active {{ str('tag')->plural($activeTags->count()) }}</span>
                            </div>
                        </div>

                        @include('people.profile._field', ['person' => $person, 'field' => 'church'])
                        @include('people.profile._field', ['person' => $person, 'field' => 'tags', 'tagOptions' => $tagOptions])
                        @if ($canViewRecruiting || $canViewAcademic)
                            @include('people.profile._field', ['person' => $person, 'field' => 'profile_selection'])
                        @endif
                    </div>
                </aside>
            </div>
        </section>

        @include('people.profile._profile-cards', [
            'person' => $person,
            'recruiterOptions' => $recruiterOptions,
            'tagOptions' => $tagOptions,
        ])

        <section class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            @include('people._drawer-recent-activity-card', [
                'person' => $person,
                'recentActivityItems' => $recentActivityItems,
            ])

            @include('people._drawer-notes-card', [
                'person' => $person,
                'noteItems' => $noteItems,
            ])
        </section>

        <section class="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(22rem,0.8fr)]">
            <div class="crm-panel-dense overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-slate-50 text-sky-700 ring-1 ring-slate-200"><x-lucide-list-tree class="h-4 w-4" /></span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Timeline</p>
                            <p class="text-xs text-slate-500">Notes, activity, events, profile changes, and affiliation history.</p>
                        </div>
                    </div>
                    <span class="crm-chip">{{ $timelineItems->count() }}</span>
                </div>

                <div class="max-h-[42rem] space-y-2 overflow-y-auto bg-white p-3">
                    @forelse ($timelineItems as $item)
                        @php($dateLabel = $item['occurred_at_date'] ?? null)
                        @php($yearLabel = $item['occurred_at_year'] ?? null)
                        <article class="rounded-xl border border-slate-200 bg-white px-3 py-3 transition hover:border-sky-200 hover:bg-sky-50/30">
                            <div class="flex items-start gap-3">
                                <div class="w-16 shrink-0 rounded-lg border border-slate-200 bg-slate-50 px-1.5 py-1.5 text-center">
                                    <p class="text-[13px] font-bold uppercase leading-none tracking-tight text-slate-950">{{ $dateLabel ?: 'Undated' }}</p>
                                    @if ($yearLabel)<p class="mt-1 text-[10px] font-semibold leading-none tracking-[0.12em] text-slate-500">{{ $yearLabel }}</p>@endif
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                                        <div>
                                            <p class="text-sm font-semibold text-slate-950">{{ $item['label'] }}</p>
                                            @if ($item['meta'])<p class="mt-0.5 text-xs font-medium text-slate-500">{{ $item['meta'] }}</p>@endif
                                        </div>
                                        <p class="text-xs text-slate-500">{{ $item['occurred_at_display'] ?? 'Undated' }}</p>
                                    </div>
                                    @if ($item['body'])
                                        <x-markdown-render :content="$item['body']" :format="$item['format'] ?? 'markdown'" class="mt-2 text-sm leading-6 text-slate-700" />
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-300 px-5 py-8 text-center text-sm text-slate-500">No timeline activity has been recorded for this person yet.</div>
                    @endforelse
                </div>
            </div>

            <div class="space-y-4">
                <section class="crm-panel-dense p-4">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 text-slate-600 ring-1 ring-slate-200"><x-lucide-shield-check class="h-4 w-4" /></span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Advanced Details</p>
                            <p class="text-xs text-slate-500">Rare, source, mailing, visibility, and legacy fields.</p>
                        </div>
                    </div>
                    <div class="mt-4 grid gap-2">
                        @include('people.profile._field', ['person' => $person, 'field' => 'source_details'])
                        @include('people.profile._field', ['person' => $person, 'field' => 'record_flags'])
                        @include('people.profile._field', ['person' => $person, 'field' => 'legacy_notes'])
                    </div>
                    <div class="mt-4 grid gap-2 rounded-xl bg-slate-50 px-3 py-3 text-xs text-slate-500 sm:grid-cols-3">
                        <p><span class="font-semibold uppercase tracking-[0.12em] text-slate-400">Last contacted</span><br>{{ optional($person->last_contacted_at)->format('M j, Y g:i A') ?: 'N/A' }}</p>
                        <p><span class="font-semibold uppercase tracking-[0.12em] text-slate-400">Last engagement</span><br>{{ optional($person->last_engagement_at)->format('M j, Y g:i A') ?: 'N/A' }}</p>
                        <p><span class="font-semibold uppercase tracking-[0.12em] text-slate-400">Last timeline</span><br>{{ optional($person->last_timeline_at)->format('M j, Y g:i A') ?: 'N/A' }}</p>
                    </div>
                </section>

                @if ($churchAffiliationHistory->isNotEmpty())
                    <section class="crm-panel-dense p-4">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100"><x-lucide-history class="h-4 w-4" /></span>
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Ministry History</p>
                                    <p class="text-xs text-slate-500">Church roles and dates.</p>
                                </div>
                            </div>
                            <span class="crm-chip">{{ $churchAffiliationHistory->count() }}</span>
                        </div>
                        <div class="mt-4 space-y-2">
                            @foreach ($churchAffiliationHistory as $affiliation)
                                <article class="rounded-xl border border-slate-200 bg-white px-3 py-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <p class="text-sm font-semibold text-slate-950">{{ App\Models\Person::ministryRoleLabel($affiliation->role) }}</p>
                                            <p class="mt-1 text-sm text-slate-700">{{ $affiliation->church?->display_name ?: 'Unknown church' }}</p>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-xs font-semibold text-slate-700">{{ $affiliation->dateRangeLabel() }}</p>
                                            @if ($affiliation->tenureLabel())<p class="mt-1 text-xs font-semibold text-emerald-700">{{ $affiliation->tenureLabel() }}</p>@endif
                                        </div>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>
        </section>
    </div>

    <div id="person-drawer-modal"></div>
</x-app-layout>
