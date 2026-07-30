@php
    $progressPercentage = $run->progressPercentage();
    $runLabel = match ($run->type) {
        'pipedrive_event_attendance' => 'Pipedrive Event Attendance Run',
        'events_nwbbc' => 'events.nwbbc.com Run',
        'coda_prospects' => 'Coda Prospect Run',
        default => 'Pipedrive Run',
    };
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-3xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">{{ $runLabel }}</p>
                <h3 class="truncate text-xl font-semibold text-slate-950">Run #{{ $run->id }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ str($run->mode)->replace('-', ' ')->title() }} from {{ str($run->source)->title() }}</p>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <span @class([
                'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold uppercase tracking-[0.14em]',
                'bg-amber-100 text-amber-700' => $run->status === 'queued',
                'bg-sky-100 text-sky-700' => $run->status === 'running',
                'bg-emerald-100 text-emerald-700' => $run->status === 'completed',
                'bg-rose-100 text-rose-700' => $run->status === 'failed',
                'bg-slate-100 text-slate-700' => $run->status === 'canceled' || ! in_array($run->status, ['queued', 'running', 'completed', 'failed', 'canceled'], true),
            ])>{{ str($run->status)->title() }}</span>

            @if (in_array($run->status, ['queued', 'running'], true))
                <form method="POST" action="{{ route('import.pipedrive.runs.cancel', $run) }}" onsubmit="return confirm('Cancel {{ strtolower($runLabel) }} #{{ $run->id }}? A running import will stop at the next safe checkpoint.');">
                    @csrf
                    <button type="submit" class="crm-button-secondary border-rose-200 text-rose-700 hover:bg-rose-50">Cancel run</button>
                </form>
            @endif
        </div>
    </div>

    <div class="space-y-5 p-5 text-sm text-slate-700">
        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="crm-muted">Started</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ \App\Support\LocalDateTime::format($run->started_at, 'M j, g:i A') ?? 'Queued' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Finished</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ \App\Support\LocalDateTime::format($run->finished_at, 'M j, g:i A') ?? 'Not finished' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Exit code</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ $run->exit_code ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Progress step</p>
                    <p class="mt-1 font-semibold text-slate-950">{{ str($run->progress_step ?? 'progress')->replace('-', ' ')->title() }}</p>
                </div>
            </div>
            @if ($run->archive_path)
                <p class="mt-4 text-xs text-slate-500">Archive: <span class="font-mono">{{ $run->archive_path }}</span></p>
            @endif
        </section>

        @if ($run->progress_message)
            <section class="rounded-2xl border border-slate-200 p-4">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <p class="font-semibold text-slate-900">{{ $run->progress_message }}</p>
                    <p class="text-xs font-medium uppercase tracking-[0.14em] text-slate-500">{{ str($run->progress_step ?? 'progress')->replace('-', ' ')->title() }}</p>
                </div>
                <div class="mt-3">
                    <div class="h-2 overflow-hidden rounded-full bg-slate-200">
                        <div class="h-full rounded-full bg-sky-500 transition-all" style="width: {{ $progressPercentage ?? ($run->status === 'completed' ? 100 : 12) }}%"></div>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-xs text-slate-500">
                        <span>
                            @if ($run->progress_total)
                                {{ number_format($run->progress_current) }} / {{ number_format($run->progress_total) }}
                            @else
                                {{ number_format($run->progress_current) }} processed
                            @endif
                        </span>
                        <span>{{ $progressPercentage !== null ? $progressPercentage.'%' : 'Working' }}</span>
                    </div>
                </div>
            </section>
        @endif

        @if ($run->type === 'coda_prospects')
            @include('import._coda-review-items', ['run' => $run])
        @endif

        @if ($run->type === 'events_nwbbc')
            @php
                $reviewItems = $run->reviewItems ?? collect();
                $pendingReviewCount = $reviewItems->where('status', 'pending')->count();
                $approvedReviewCount = $reviewItems->where('status', 'approved')->count();
                $skippedReviewCount = $reviewItems->where('status', 'skipped')->count();
            @endphp

            @if ($run->mode === 'dry-run' && $run->status === 'completed')
                <section class="rounded-2xl border border-sky-200 bg-sky-50 p-4">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="font-semibold text-slate-950">Sync With Approved Decisions</p>
                            <p class="mt-1 text-xs text-sky-900">Approved review choices will be applied. Pending review items will be skipped.</p>
                        </div>
                        <form method="POST" action="{{ route('import.events-nwbbc.runs.sync-approved', $run) }}" onsubmit="return confirm('Sync these events using approved review decisions from run #{{ $run->id }}? Unapproved attendees will be skipped.');">
                            @csrf
                            <button type="submit" class="crm-button-primary">Sync approved</button>
                        </form>
                    </div>
                </section>
            @endif

            @if ($reviewItems->isNotEmpty())
                <section class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-amber-700">Identity Review</p>
                            <h4 class="mt-1 text-base font-semibold text-slate-950">{{ number_format($reviewItems->count()) }} {{ str('decision')->plural($reviewItems->count()) }}</h4>
                        </div>
                        <div class="flex flex-wrap gap-2 text-xs font-semibold uppercase tracking-[0.12em]">
                            <span class="rounded-full bg-white px-2.5 py-1 text-amber-800">{{ $pendingReviewCount }} pending</span>
                            <span class="rounded-full bg-white px-2.5 py-1 text-emerald-700">{{ $approvedReviewCount }} approved</span>
                            <span class="rounded-full bg-white px-2.5 py-1 text-slate-600">{{ $skippedReviewCount }} skipped</span>
                        </div>
                    </div>

                    <div class="mt-4 space-y-4">
                        @foreach ($reviewItems as $item)
                            @php
                                $sourcePerson = data_get($item->source_payload, 'person', []);
                                $sourceChurch = $item->type === \App\Models\ImportReviewItem::TYPE_EVENTS_NWBBC_CHURCH ? ($item->source_payload ?? []) : [];
                                $isChurchReview = $item->type === \App\Models\ImportReviewItem::TYPE_EVENTS_NWBBC_CHURCH;
                                $proposed = $item->proposed_payload ?? [];
                                $candidates = collect($item->candidate_payload ?? []);
                                $warnings = collect($item->warnings ?? []);
                                $displayName = $isChurchReview
                                    ? ($sourceChurch['name'] ?? '')
                                    : trim(($proposed['first_name'] ?? data_get($sourcePerson, 'first_name', '')).' '.($proposed['last_name'] ?? data_get($sourcePerson, 'last_name', '')));
                            @endphp
                            <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div>
                                        <p class="font-semibold text-slate-950">{{ $displayName ?: ($isChurchReview ? 'Unnamed church' : 'Unnamed attendee') }}</p>
                                        <p class="mt-1 text-xs text-slate-500">Events {{ $isChurchReview ? 'church' : 'person' }} #{{ $item->source_id }} · {{ str($item->proposed_action)->replace('_', ' ')->title() }}</p>
                                    </div>
                                    <span @class([
                                        'inline-flex self-start rounded-full px-2.5 py-1 text-xs font-semibold uppercase tracking-[0.14em]',
                                        'bg-amber-100 text-amber-700' => $item->status === 'pending',
                                        'bg-emerald-100 text-emerald-700' => $item->status === 'approved',
                                        'bg-slate-100 text-slate-700' => $item->status === 'skipped' || ! in_array($item->status, ['pending', 'approved', 'skipped'], true),
                                    ])>{{ str($item->status)->title() }}</span>
                                </div>

                                @if ($isChurchReview)
                                    <dl class="mt-3 grid gap-x-4 gap-y-1 text-xs text-slate-600 sm:grid-cols-2">
                                        <div><dt class="font-semibold text-slate-500">City</dt><dd>{{ $sourceChurch['city'] ?? 'N/A' }}</dd></div>
                                        <div><dt class="font-semibold text-slate-500">State</dt><dd>{{ $sourceChurch['state'] ?? 'N/A' }}</dd></div>
                                    </dl>
                                @else
                                    <dl class="mt-3 grid gap-x-4 gap-y-1 text-xs text-slate-600 sm:grid-cols-2">
                                        <div><dt class="font-semibold text-slate-500">Email</dt><dd>{{ $proposed['email'] ?? data_get($sourcePerson, 'email') ?? 'N/A' }}</dd></div>
                                        <div><dt class="font-semibold text-slate-500">Phone</dt><dd>{{ data_get($sourcePerson, 'phone') ?? 'N/A' }}</dd></div>
                                        <div><dt class="font-semibold text-slate-500">Birthday</dt><dd>{{ $proposed['birthday'] ?? data_get($sourcePerson, 'birthdate') ?? 'N/A' }}</dd></div>
                                        <div><dt class="font-semibold text-slate-500">Church</dt><dd>{{ data_get($item->source_payload, 'church.name') ?? 'N/A' }}</dd></div>
                                    </dl>
                                @endif

                                @if ($warnings->isNotEmpty())
                                    <div class="mt-3 rounded-xl bg-amber-100 px-3 py-2 text-xs text-amber-900">
                                        @foreach ($warnings as $warning)
                                            <p>{{ $warning }}</p>
                                        @endforeach
                                    </div>
                                @endif

                                @if ($item->selected_action)
                                    <p class="mt-3 rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                        Decision: {{ str($item->selected_action)->replace('_', ' ')->title() }}
                                        @if ($item->selectedPerson)
                                            · {{ $item->selectedPerson->full_name }}
                                        @endif
                                        @if ($item->selectedChurch)
                                            · {{ $item->selectedChurch->display_name }}
                                        @endif
                                        @if ($item->applied_at)
                                            · Applied {{ \App\Support\LocalDateTime::format($item->applied_at, 'M j, g:i A') }}
                                        @endif
                                    </p>
                                @endif

                                @if (! $item->applied_at)
                                    @if ($candidates->isNotEmpty())
                                        <div class="mt-4 space-y-2">
                                            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Possible Matches</p>
                                            @foreach ($candidates as $candidate)
                                                <div class="flex flex-col gap-2 rounded-xl border border-slate-200 p-3 sm:flex-row sm:items-center sm:justify-between">
                                                    <div class="text-xs text-slate-600">
                                                        <p class="font-semibold text-slate-900">{{ $candidate['name'] ?? ($isChurchReview ? 'Unknown church' : 'Unknown person') }}</p>
                                                        <p>{{ collect([$candidate['church'] ?? null, isset($candidate['age']) ? 'Age '.$candidate['age'] : null, $candidate['birthday'] ?? null])->filter()->join(' · ') ?: 'No additional details' }}</p>
                                                    </div>
                                                    <form method="POST" action="{{ route('import.events-nwbbc.review-items.update', $item) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="decision" value="{{ $isChurchReview ? 'match_church' : 'match_person' }}">
                                                        <input type="hidden" name="{{ $isChurchReview ? 'selected_church_id' : 'selected_person_id' }}" value="{{ $candidate['id'] }}">
                                                        <button type="submit" class="crm-button-secondary">Use match</button>
                                                    </form>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="mt-4 grid gap-3 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
                                        <form method="POST" action="{{ route('import.events-nwbbc.review-items.update', $item) }}" class="space-y-3">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="decision" value="{{ $isChurchReview ? 'match_church' : 'match_person' }}">
                                            @if ($isChurchReview)
                                                <x-church-search-select name="selected_church_id" label="Choose Different CRM Church" :required="true" />
                                            @else
                                                <x-person-search-select name="selected_person_id" label="Choose Different CRM Person" empty-option="No person selected" :min-chars="2" :show-selected-details="true" :required="true" />
                                            @endif
                                            <button type="submit" class="crm-button-secondary">Use selected {{ $isChurchReview ? 'church' : 'person' }}</button>
                                        </form>
                                        <div class="flex flex-wrap gap-2 lg:justify-end">
                                            <form method="POST" action="{{ route('import.events-nwbbc.review-items.update', $item) }}">
                                                @csrf
                                                @method('PATCH')
                                                 <input type="hidden" name="decision" value="{{ $isChurchReview ? 'create_church' : 'create_person' }}">
                                                <button type="submit" class="crm-button-primary">Approve create</button>
                                            </form>
                                            <form method="POST" action="{{ route('import.events-nwbbc.review-items.update', $item) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="decision" value="skip">
                                                <button type="submit" class="crm-button-secondary border-slate-300 text-slate-600">Skip</button>
                                            </form>
                                        </div>
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        @endif

        @if ($run->error)
            <p class="rounded-xl bg-rose-50 p-3 text-sm text-rose-800">{{ $run->error }}</p>
        @endif

        <section>
            <div class="mb-2 flex items-center justify-between">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Log Output</p>
            </div>
            <pre class="max-h-[32rem] overflow-auto rounded-2xl bg-slate-950 p-4 text-xs leading-5 text-slate-100">{{ $run->output ?: 'No output yet.' }}</pre>
        </section>
    </div>
</aside>
