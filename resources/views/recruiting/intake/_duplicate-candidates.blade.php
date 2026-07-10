@php
    $orderedGroups = collect(['Strong', 'Medium', 'Related']);
    $candidateGroups = $candidates->groupBy('confidence');
@endphp

@if (! $searched)
    <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-500">
        Enter a name, birthday, church, address, phone, or email to check for possible existing people.
    </div>
@elseif ($candidates->isEmpty())
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
        No likely existing person found yet.
    </div>
@else
    <div class="space-y-3">
        @foreach ($orderedGroups as $group)
            @php
                $groupCandidates = $candidateGroups->get($group, collect());
            @endphp

            @if ($groupCandidates->isNotEmpty())
                <div class="space-y-2">
                    <p @class([
                        'text-xs font-semibold uppercase tracking-[0.16em]',
                        'text-rose-700' => $group === 'Strong',
                        'text-amber-700' => $group === 'Medium',
                        'text-slate-500' => $group === 'Related',
                    ])>{{ $group === 'Related' ? 'Related records' : $group.' duplicate signals' }}</p>

                    @foreach ($groupCandidates as $candidate)
                        @php
                            $person = $candidate['person'];
                            $church = $person->homeChurch;
                            $details = collect([
                                $person->birthday ? $person->birthday->format('M j, Y').($person->age ? ' (age '.$person->age.')' : '') : null,
                                $person->effectiveHsGradYear() ? 'HS '.$person->effectiveHsGradYear() : null,
                                $church?->display_name,
                            ])->filter()->join(' · ');
                            $contact = collect([$person->formatted_phone, $person->email])->filter()->join(' · ');
                        @endphp

                        <div @class([
                            'rounded-2xl border bg-white p-3 shadow-sm',
                            'border-rose-200' => $candidate['confidence'] === 'Strong',
                            'border-amber-200' => $candidate['confidence'] === 'Medium',
                            'border-slate-200' => $candidate['confidence'] === 'Related',
                        ])>
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-semibold text-slate-950">{{ $person->full_name }}</p>
                                        @foreach ($person->profileSummaries() as $summary)
                                            <x-profile-summary-pill :summary="$summary" />
                                        @endforeach
                                    </div>
                                    @if ($details !== '')
                                        <p class="mt-1 text-sm leading-5 text-slate-600">{{ $details }}</p>
                                    @endif
                                    @if ($contact !== '')
                                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ $contact }}</p>
                                    @endif
                                </div>

                                <button type="button" class="shrink-0 rounded-lg bg-slate-950 px-3 py-2 text-xs font-semibold text-white transition hover:bg-slate-800" @click="useExistingRecruit({{ $person->id }}, @js($person->full_name))">
                                    Use this
                                </button>
                            </div>

                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @foreach ($candidate['signals']->take(4) as $signal)
                                    <span @class([
                                        'rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1',
                                        'bg-rose-50 text-rose-700 ring-rose-200' => $signal['strength'] === 'Strong',
                                        'bg-amber-50 text-amber-700 ring-amber-200' => $signal['strength'] === 'Medium',
                                        'bg-slate-100 text-slate-600 ring-slate-200' => $signal['strength'] === 'Weak',
                                    ])>{{ $signal['label'] }}</span>
                                @endforeach
                            </div>

                            <div class="mt-2 flex items-center justify-between gap-2 text-[11px] text-slate-400">
                                <span>Score {{ $candidate['score'] }}</span>
                                <span>Updated {{ $person->updated_at?->format('M j, Y') }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        @endforeach
    </div>
@endif
