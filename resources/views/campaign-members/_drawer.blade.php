@php
    $person = $member->person;
    $church = $person->homeChurch;
    $profileSummaries = collect($person->profileSummaries($viewer));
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
                <a href="{{ route('people.show', $person) }}" class="crm-drawer-icon-button" title="Full profile" aria-label="Open full profile"><x-lucide-external-link class="h-4 w-4" /></a>
                <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" title="Close" aria-label="Close"><x-lucide-x class="h-4 w-4" /></button>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            @unless ($member->isSuppressed())
                <button hx-get="{{ route('campaign-members.calls.modal', $member) }}" hx-target="#campaign-member-modal" hx-swap="innerHTML" class="crm-button-primary"><x-lucide-phone class="h-4 w-4" /> Log call</button>
            @endunless
            <button hx-get="{{ route('campaign-members.notes.modal', $member) }}" hx-target="#campaign-member-modal" hx-swap="innerHTML" class="crm-button-secondary"><x-lucide-notebook-pen class="h-4 w-4" /> Add campaign note</button>
            @if ($person->phone)<a href="tel:{{ $person->phone }}" class="crm-button-secondary"><x-lucide-phone-call class="h-4 w-4" /> {{ $person->formatted_phone }}</a>@endif
            @if ($person->email)<a href="mailto:{{ $person->email }}" class="crm-button-secondary"><x-lucide-mail class="h-4 w-4" /> Email</a>@endif
        </div>
    </header>

    <div class="space-y-4 p-5 text-sm text-slate-700">
        @if ($member->isSuppressed())
            <section class="rounded-2xl border border-rose-200 bg-rose-50 p-4"><p class="font-semibold text-rose-900">Do not call</p><p class="mt-1 text-rose-800">{{ $member->suppression_reason ?: 'No reason recorded.' }}</p><form method="POST" action="{{ route('campaign-members.unsuppress', $member) }}" hx-post="{{ route('campaign-members.unsuppress', $member) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="mt-3 flex gap-2">@csrf<input name="reason" class="crm-input-dense" placeholder="Reason for removing suppression"><button class="crm-button-secondary" type="submit">Restore calling</button></form></section>
        @else
            <details class="rounded-2xl border border-slate-200 bg-white p-4"><summary class="cursor-pointer font-semibold text-slate-700">Mark do not call</summary><form method="POST" action="{{ route('campaign-members.suppress', $member) }}" hx-post="{{ route('campaign-members.suppress', $member) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="mt-3 flex gap-2">@csrf<input name="reason" class="crm-input-dense" required placeholder="Suppression reason"><button class="rounded-lg bg-rose-600 px-3 py-2 text-sm font-semibold text-white" type="submit">Suppress</button></form></details>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="grid gap-4 sm:grid-cols-2">
                <form method="POST" action="{{ route('campaign-members.stage.update', $member) }}" hx-patch="{{ route('campaign-members.stage.update', $member) }}" hx-target="#record-drawer" hx-swap="innerHTML">@csrf @method('PATCH')<label class="block"><span class="text-xs font-bold uppercase tracking-wide text-slate-400">Stage</span><select name="stage_id" class="crm-select-dense mt-1" onchange="this.form.requestSubmit()" @disabled($member->isSuppressed())>@foreach ($member->campaign->stages->where('is_active', true) as $stage)<option value="{{ $stage->id }}" @selected($stage->id === $member->current_stage_id)>{{ $stage->name }}</option>@endforeach</select></label></form>
                <form method="POST" action="{{ route('campaign-members.caller.update', $member) }}" hx-patch="{{ route('campaign-members.caller.update', $member) }}" hx-target="#record-drawer" hx-swap="innerHTML">@csrf @method('PATCH')<label class="block"><span class="text-xs font-bold uppercase tracking-wide text-slate-400">Caller</span><select name="assignee_id" class="crm-select-dense mt-1" onchange="this.form.requestSubmit()"><option value="">Unassigned</option>@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}" @selected($assignee->id === $member->currentAssignment?->user_id)>{{ $assignee->name }}</option>@endforeach</select></label></form>
                <div><p class="text-xs font-bold uppercase tracking-wide text-slate-400">Time in stage</p><p class="mt-1 font-semibold text-slate-900">{{ $member->current_stage_entered_at?->diffForHumans(now(), true) ?: 'Unknown' }}</p></div>
                <div><p class="text-xs font-bold uppercase tracking-wide text-slate-400">Last call</p><p class="mt-1 font-semibold text-slate-900">{{ App\Support\LocalDateTime::format($member->last_called_at, 'M j, Y g:i A') ?: 'Never' }}</p></div>
                <div><p class="text-xs font-bold uppercase tracking-wide text-slate-400">Follow-up</p><p @class(['mt-1 font-semibold', 'text-amber-700' => $member->next_follow_up_at?->isPast(), 'text-slate-900' => ! $member->next_follow_up_at?->isPast()])>{{ App\Support\LocalDateTime::format($member->next_follow_up_at, 'M j, Y g:i A') ?: 'None' }}</p></div>
            </div>
        </section>

        @include('people._drawer-recent-activity-card', [
            'person' => $person,
            'recentActivityItems' => $recentActivityItems,
        ])

        @include('people._drawer-notes-card', [
            'person' => $person,
            'noteItems' => $noteItems,
        ])

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Person context</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div><p class="text-xs text-slate-400">Phone</p><p class="font-semibold text-slate-900">{{ $person->formatted_phone ?: 'Not recorded' }}</p></div>
                <div><p class="text-xs text-slate-400">Email</p><p class="break-all font-semibold text-slate-900">{{ $person->email ?: 'Not recorded' }}</p></div>
                <div class="sm:col-span-2"><p class="text-xs text-slate-400">Address</p><p class="font-semibold text-slate-900">{{ collect([$person->address_street, $person->address_city, $person->address_state, $person->address_zip])->filter()->join(', ') ?: 'Not recorded' }}</p></div>
                @if ($person->spouse)<div><p class="text-xs text-slate-400">Spouse</p><p class="font-semibold text-slate-900">{{ $person->spouse->full_name }}</p></div>@endif
            </div>
            @if ($profileSummaries->isNotEmpty())<div class="mt-3 flex flex-wrap gap-1.5">@foreach ($profileSummaries as $summary)<span class="crm-chip">{{ collect([$summary['label'], $summary['detail']])->filter()->join(': ') }}</span>@endforeach</div>@endif
        </section>

        @if ($church)
            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-600">Current home church</p><h3 class="mt-1 font-semibold text-slate-950">{{ $church->display_name }}</h3><div class="mt-3 grid gap-3 sm:grid-cols-2"><div><p class="text-xs text-slate-400">Pastor</p><p class="font-semibold">{{ $church->seniorPastor?->full_name ?: $church->pastor ?: 'Not linked' }}</p></div><div><p class="text-xs text-slate-400">Phone</p><p class="font-semibold">{{ $church->phone ?: 'Not recorded' }}</p></div><div><p class="text-xs text-slate-400">Email</p><p class="font-semibold">{{ $church->email ?: 'Not recorded' }}</p></div><div><p class="text-xs text-slate-400">Website</p><p class="break-all font-semibold">{{ $church->website ?: 'Not recorded' }}</p></div><div class="sm:col-span-2"><p class="text-xs text-slate-400">Address</p><p class="font-semibold">{{ collect([$church->address_street, $church->address_city, $church->address_state, $church->address_zip])->filter()->join(', ') ?: 'Not recorded' }}</p></div></div></section>
        @endif

        @include('people._drawer-tags-card', ['person' => $person])

        <section class="rounded-2xl border border-slate-200 bg-white p-4"><h3 class="font-semibold text-slate-950">Campaign calls</h3><div class="mt-3 space-y-3">@forelse ($activities as $activity)<article class="border-l-2 border-cyan-300 pl-3"><div class="flex justify-between gap-3"><p class="font-semibold text-slate-800">{{ $activity->title }}</p><time class="text-xs text-slate-500">{{ App\Support\LocalDateTime::format($activity->occurred_at, 'M j, Y') }}</time></div>@if ($activity->body)<p class="mt-1 whitespace-pre-line text-slate-600">{{ $activity->body }}</p>@endif @if ($activity->follow_up_at)<p class="mt-1 text-xs font-semibold text-amber-700">Follow-up {{ App\Support\LocalDateTime::format($activity->follow_up_at, 'M j, g:i A') }}</p>@endif</article>@empty<p class="text-slate-500">No calls recorded.</p>@endforelse</div></section>
        <section class="rounded-2xl border border-slate-200 bg-white p-4"><h3 class="font-semibold text-slate-950">Campaign notes</h3><div class="mt-3 space-y-3">@forelse ($member->notes->sortByDesc('created_at') as $note)<article class="rounded-xl bg-slate-50 p-3"><p class="whitespace-pre-line text-slate-700">{{ $note->body }}</p><p class="mt-2 text-xs text-slate-400">{{ $note->creator?->name }} · {{ App\Support\LocalDateTime::format($note->created_at, 'M j, Y') }}</p></article>@empty<p class="text-slate-500">No campaign notes recorded.</p>@endforelse</div></section>
        <section class="rounded-2xl border border-slate-200 bg-white p-4"><h3 class="font-semibold text-slate-950">Campaign history</h3><div class="mt-3 space-y-3">@forelse ($history as $event)<article class="border-l-2 border-slate-200 pl-3"><p><span class="font-semibold">{{ $event['kind'] }}:</span> {{ $event['text'] ?: 'No reason recorded' }}</p><p class="mt-1 text-xs text-slate-400">{{ App\Support\LocalDateTime::format($event['at'], 'M j, Y g:i A') }}@if ($event['actor']) · {{ $event['actor'] }}@endif @if ($event['source']) · {{ str($event['source'])->headline() }}@endif</p></article>@empty<p class="text-slate-500">No history recorded.</p>@endforelse</div></section>
    </div>
    <div id="campaign-member-modal"></div>
</aside>
<div id="person-drawer-modal"></div>
