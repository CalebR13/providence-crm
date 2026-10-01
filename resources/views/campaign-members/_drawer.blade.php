@php
    $person = $member->person;
    $church = $person->homeChurch;
    $tableContext = $tableContext ?? [];
    if (! filled($tableContext['campaign_id'] ?? null)) {
        $tableContext['campaign_id'] = $member->campaign_id;
    }
    $removeUrl = route('campaign-members.destroy', array_merge(['campaignMember' => $member->id], $tableContext));
    $profileSummaries = collect($person->profileSummaries($viewer));
    $editable = $member->campaign->isActive();
    $canManage = $canManage ?? false;
    $history = collect()
        ->concat($member->stageEvents->map(fn ($event) => ['at' => $event->occurred_at, 'kind' => 'Stage', 'text' => ($event->fromStage?->name ?: 'Added').' to '.($event->toStage?->name ?: 'None'), 'actor' => $event->creator?->name, 'source' => $event->source]))
        ->concat($member->assignmentEvents->map(fn ($event) => ['at' => $event->occurred_at, 'kind' => 'Caller', 'text' => ($event->fromUser?->name ?: 'Unassigned').' to '.($event->toUser?->name ?: 'Unassigned'), 'actor' => $event->creator?->name, 'source' => $event->source]))
        ->concat($member->suppressionEvents->map(fn ($event) => ['at' => $event->occurred_at, 'kind' => $event->suppressed ? 'Do not call' : 'Calling restored', 'text' => $event->reason, 'actor' => $event->creator?->name, 'source' => $event->source]))
        ->sortByDesc('at');
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl" data-drawer-key="campaign-members:{{ $member->id }}">
    <header class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 shadow-sm backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-cyan-600">{{ $member->campaign->name }}</p>
                <h2 class="mt-1 truncate text-2xl font-semibold text-slate-950">{{ $person->full_name }}</h2>
                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-slate-600">
                    @if ($church)
                        <a href="{{ route('churches.show', $church) }}" hx-get="{{ route('churches.drawer', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $church->id }}" class="font-semibold text-sky-700 hover:text-sky-900">{{ $church->display_name }}</a>
                    @else
                        <span>No home church</span>
                    @endif
                </div>
            </div>
            <div class="flex shrink-0 gap-1.5">
                @if ($canManage)<a href="{{ route('people.show', $person) }}" class="crm-drawer-icon-button" title="Full profile" aria-label="Open full profile"><x-lucide-external-link class="h-4 w-4" /></a>@endif
                <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" title="Close" aria-label="Close"><x-lucide-x class="h-4 w-4" /></button>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            @if ($person->phone)
                <a href="tel:{{ $person->phone }}" class="crm-button-secondary gap-2"><x-lucide-phone-call class="h-4 w-4" /> Call {{ $person->formatted_phone }}</a>
            @endif
            @if ($person->email)
                <a href="mailto:{{ $person->email }}" class="crm-button-secondary gap-2"><x-lucide-mail class="h-4 w-4" /> Email</a>
            @endif
            @if ($editable && $canManage)<form method="POST" action="{{ $removeUrl }}" hx-delete="{{ $removeUrl }}" hx-confirm="Permanently remove {{ $person->full_name }} from this campaign? This cannot be undone.">
                @csrf
                @method('DELETE')
                <button type="submit" class="crm-button-secondary gap-2 text-red-600 hover:text-red-700"><x-lucide-user-x class="h-4 w-4" /> Remove from campaign</button>
            </form>@endif
        </div>
    </header>

    <div class="space-y-4 p-5 text-sm text-slate-700">
        <section @class([
            'overflow-hidden rounded-3xl border shadow-sm',
            'border-rose-200 bg-rose-50' => $member->isSuppressed(),
            'border-cyan-200 bg-gradient-to-br from-cyan-50 via-white to-white' => ! $member->isSuppressed(),
        ])>
            <div class="p-5">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span @class([
                                'inline-flex h-9 w-9 items-center justify-center rounded-xl ring-1',
                                'bg-rose-100 text-rose-700 ring-rose-200' => $member->isSuppressed(),
                                'bg-cyan-100 text-cyan-800 ring-cyan-200' => ! $member->isSuppressed(),
                            ])>
                                @if ($member->isSuppressed())
                                    <x-lucide-phone-off class="h-4 w-4" />
                                @else
                                    <x-lucide-milestone class="h-4 w-4" />
                                @endif
                            </span>
                            <p class="text-xs font-bold uppercase tracking-[0.16em] text-slate-500">Current stage</p>
                        </div>
                        <h3 @class([
                            'mt-3 text-3xl font-bold tracking-tight',
                            'text-rose-950' => $member->isSuppressed(),
                            'text-slate-950' => ! $member->isSuppressed(),
                        ])>{{ $member->currentStage?->name ?: 'No stage' }}</h3>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $member->current_stage_entered_at ? $member->current_stage_entered_at->diffForHumans(now(), true).' in this stage' : 'Stage timing unavailable' }}
                        </p>
                    </div>
                    @if ($editable)<button type="button" hx-get="{{ route('campaign-members.activities.modal', array_merge(['campaignMember' => $member->id], $tableContext)) }}" hx-target="#campaign-member-modal" hx-swap="outerHTML" class="crm-button-primary shrink-0 gap-2 px-4 py-2.5">
                        <x-lucide-plus class="h-4 w-4" /> Add activity
                    </button>@endif
                </div>

                @if ($member->isSuppressed())
                    <div class="mt-4 rounded-2xl border border-rose-200 bg-white/70 p-3">
                        <p class="text-xs font-bold uppercase tracking-wide text-rose-700">Do not call reason</p>
                        <p class="mt-1 text-rose-900">{{ $member->suppression_reason ?: 'No reason recorded.' }}</p>
                    </div>
                @endif

                <div class="mt-5 grid gap-4 border-t border-slate-200/80 pt-4 sm:grid-cols-3">
                    @if ($editable && $canManage)<form method="POST" action="{{ route('campaign-members.caller.update', array_merge(['campaignMember' => $member->id], $tableContext)) }}" hx-patch="{{ route('campaign-members.caller.update', array_merge(['campaignMember' => $member->id], $tableContext)) }}" hx-target="#record-drawer" hx-swap="innerHTML">
                        @csrf
                        @method('PATCH')
                        <label class="block">
                            <span class="text-xs font-bold uppercase tracking-wide text-slate-400">Caller</span>
                            <select name="assignee_id" class="crm-select-dense mt-1" onchange="this.form.requestSubmit()">
                                <option value="">Unassigned</option>
                                @if ($member->currentAssignment && ! $assignees->contains('id', $member->currentAssignment->user_id))
                                    <option value="{{ $member->currentAssignment->user_id }}" selected disabled>{{ $member->currentAssignment->user?->name ?: 'Unavailable caller' }} (unavailable)</option>
                                @endif
                                @foreach ($assignees as $assignee)
                                    <option value="{{ $assignee->id }}" @selected($assignee->id === $member->currentAssignment?->user_id)>{{ $assignee->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </form>@else<div><p class="text-xs font-bold uppercase tracking-wide text-slate-400">Caller</p><p class="mt-1 font-semibold text-slate-900">{{ $member->currentAssignment?->user?->name ?: 'Unassigned' }}</p></div>@endif
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Last logged call</p>
                        <p class="mt-1 font-semibold text-slate-900">{{ App\Support\LocalDateTime::format($member->last_called_at, 'M j, Y g:i A') ?: 'Never' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Follow-up</p>
                        <p @class(['mt-1 font-semibold', 'text-amber-700' => $member->next_follow_up_at?->isPast(), 'text-slate-900' => ! $member->next_follow_up_at?->isPast()])>{{ App\Support\LocalDateTime::format($member->next_follow_up_at, 'M j, Y g:i A') ?: 'None' }}</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-violet-200 bg-white p-4 shadow-sm shadow-slate-950/5">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-violet-50 text-violet-700 ring-1 ring-violet-100"><x-lucide-notebook-pen class="h-4 w-4" /></span>
                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-[0.16em] text-violet-700">Campaign notes</h3>
                        <p class="text-xs text-slate-500">Context specific to this campaign.</p>
                    </div>
                </div>
                @if ($editable)<button type="button" hx-get="{{ route('campaign-members.notes.modal', $member) }}" hx-target="#campaign-member-modal" hx-swap="outerHTML" class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-violet-600 text-white shadow-sm transition hover:bg-violet-700" aria-label="Add campaign note" title="Add campaign note">
                    <x-lucide-plus class="h-4 w-4" />
                </button>@endif
            </div>
            <div class="mt-3 space-y-2">
                @forelse ($member->notes->sortByDesc('created_at') as $note)
                    <article class="rounded-xl border border-violet-100 bg-violet-50/40 px-3 py-2.5">
                        <x-markdown-render :content="$note->body" :format="$note->format" class="text-sm leading-5 text-slate-700 [&_p]:my-0" />
                        <p class="mt-1.5 text-[11px] text-slate-500">{{ $note->creator?->name }} · {{ App\Support\LocalDateTime::format($note->created_at, 'M j, Y g:i A') }}</p>
                    </article>
                @empty
                    <div class="rounded-xl border border-dashed border-violet-200 px-4 py-4 text-center text-sm text-slate-500">No campaign notes recorded.</div>
                @endforelse
            </div>
        </section>

        <details class="group rounded-2xl border border-slate-200 bg-white shadow-sm shadow-slate-950/5">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-4">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-history class="h-4 w-4" /></span>
                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-700">Campaign history</h3>
                        <p class="text-xs text-slate-500">Activities, stage changes, assignments, and calling preferences.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span class="crm-chip">{{ $activities->count() + $history->count() }}</span>
                    <x-lucide-chevron-down class="h-4 w-4 text-slate-400 transition group-open:rotate-180" />
                </div>
            </summary>
            <div class="space-y-5 border-t border-slate-100 px-4 pb-4 pt-3">
                <div>
                    <h4 class="text-xs font-bold uppercase tracking-wide text-slate-400">Campaign activities</h4>
                    <div class="mt-2 space-y-2">
                        @forelse ($activities as $activity)
                            <article class="border-l-2 border-cyan-300 py-0.5 pl-3">
                                <div class="flex justify-between gap-3">
                                    <p class="font-semibold text-slate-800">{{ $activity->title }}</p>
                                    <span class="shrink-0 text-xs font-medium text-slate-400">{{ str($activity->type)->replace('_', ' ')->headline() }}</span>
                                    <time class="shrink-0 text-xs text-slate-500">{{ App\Support\LocalDateTime::format($activity->occurred_at, 'M j, Y') }}</time>
                                </div>
                                @if ($activity->body)
                                    <x-markdown-render :content="$activity->body" :format="$activity->format ?? 'markdown'" class="mt-1 text-sm leading-5 text-slate-600 [&_p]:my-0" />
                                @endif
                                @if ($activity->follow_up_at)
                                    <p class="mt-1 text-xs font-semibold text-amber-700">Follow-up {{ App\Support\LocalDateTime::format($activity->follow_up_at, 'M j, g:i A') }}</p>
                                @endif
                            </article>
                        @empty
                            <p class="text-slate-500">No campaign activities recorded.</p>
                        @endforelse
                    </div>
                </div>
                <div>
                    <h4 class="text-xs font-bold uppercase tracking-wide text-slate-400">Status history</h4>
                    <div class="mt-2 space-y-2">
                        @forelse ($history as $event)
                            <article class="border-l-2 border-slate-200 py-0.5 pl-3">
                                <p><span class="font-semibold">{{ $event['kind'] }}:</span> {{ $event['text'] ?: 'No reason recorded' }}</p>
                                <p class="mt-0.5 text-xs text-slate-400">{{ App\Support\LocalDateTime::format($event['at'], 'M j, Y g:i A') }}@if ($event['actor']) · {{ $event['actor'] }}@endif @if ($event['source']) · {{ str($event['source'])->headline() }}@endif</p>
                            </article>
                        @empty
                            <p class="text-slate-500">No history recorded.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </details>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Person context</p>
                    <p class="text-xs text-slate-500">Contact and profile details useful for this conversation.</p>
                </div>
                @if ($canManage)<a href="{{ route('people.show', $person) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-sky-700 hover:text-sky-900">Full profile <x-lucide-arrow-up-right class="h-3.5 w-3.5" /></a>@endif
            </div>
            @if ($profileSummaries->isNotEmpty())
                <div class="mt-3 flex flex-wrap gap-1.5">
                    @foreach ($profileSummaries as $summary)
                        <span class="crm-chip">{{ collect([$summary['label'], $summary['detail']])->filter()->join(': ') }}</span>
                    @endforeach
                </div>
            @endif
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div><p class="text-xs text-slate-400">Phone</p><p class="font-semibold text-slate-900">{{ $person->formatted_phone ?: 'Not recorded' }}</p></div>
                <div><p class="text-xs text-slate-400">Email</p><p class="break-all font-semibold text-slate-900">{{ $person->email ?: 'Not recorded' }}</p></div>
                <div class="sm:col-span-2"><p class="text-xs text-slate-400">Address</p><p class="font-semibold text-slate-900">{{ collect([$person->address_street, $person->address_city, $person->address_state, $person->address_zip])->filter()->join(', ') ?: 'Not recorded' }}</p></div>
                @if ($person->spouse)
                    <div><p class="text-xs text-slate-400">Spouse</p><p class="font-semibold text-slate-900">{{ $person->spouse->full_name }}</p></div>
                @endif
            </div>
        </section>

        @if ($church)
            <details class="group rounded-2xl border border-slate-200 bg-white shadow-sm">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-600">Current home church</p>
                        <h3 class="mt-1 font-semibold text-slate-950">{{ $church->display_name }}</h3>
                    </div>
                    <x-lucide-chevron-down class="h-4 w-4 text-slate-400 transition group-open:rotate-180" />
                </summary>
                <div class="grid gap-3 border-t border-slate-100 px-4 pb-4 pt-3 sm:grid-cols-2">
                    <div><p class="text-xs text-slate-400">Pastor</p><p class="font-semibold">{{ $church->seniorPastor?->full_name ?: $church->pastor ?: 'Not linked' }}</p></div>
                    <div><p class="text-xs text-slate-400">Phone</p><p class="font-semibold">{{ $church->phone ?: 'Not recorded' }}</p></div>
                    <div><p class="text-xs text-slate-400">Email</p><p class="font-semibold">{{ $church->email ?: 'Not recorded' }}</p></div>
                    <div><p class="text-xs text-slate-400">Website</p><p class="break-all font-semibold">{{ $church->website ?: 'Not recorded' }}</p></div>
                    <div class="sm:col-span-2"><p class="text-xs text-slate-400">Address</p><p class="font-semibold">{{ collect([$church->address_street, $church->address_city, $church->address_state, $church->address_zip])->filter()->join(', ') ?: 'Not recorded' }}</p></div>
                </div>
            </details>
        @endif

        @include('people._drawer-recent-activity-card', [
            'person' => $person,
            'recentActivityItems' => $recentActivityItems,
            'compact' => true,
            'nestedScroll' => false,
            'heading' => 'Person activity',
            'description' => 'General communications, events, and speaking.',
        ])

        @include('people._drawer-notes-card', [
            'person' => $person,
            'noteItems' => $noteItems,
            'compact' => true,
            'nestedScroll' => false,
            'heading' => 'Person notes',
            'description' => 'General background and internal context.',
        ])

        @include('people._drawer-tags-card', ['person' => $person])
    </div>
</aside>
<div id="campaign-member-modal"></div>
<div id="person-drawer-modal"></div>
