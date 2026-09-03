<tr class="hover:bg-sky-50/40" data-row-id="{{ $person->id }}" data-email="{{ $person->email }}" data-name="{{ $person->full_name }}" data-primary="{{ $person->recruitingStageLabel() }}" data-secondary="{{ $person->homeChurch?->display_name }}" data-phone="{{ $person->formatted_phone }}" data-url="{{ route('people.show', $person) }}">
    <td><input type="checkbox" value="{{ $person->id }}" :checked="isRowSelected('{{ $person->id }}')" @click="toggleRow('{{ $person->id }}', $event.target.checked, $event)" class="row-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></td>
    @foreach ($selectedColumns as $key)
        @switch($key)
            @case('name')
                <td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', ['person' => $person, 'snapshot' => 'recruiting']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="hover:text-sky-700">{{ $person->full_name }}</a></td>
                @break
            @case('profiles')
                @php
                    $profileSummaries = collect($person->profileSummaries(auth()->user()))
                        ->filter(fn (array $summary) => in_array($summary['tone'], ['ministry', 'academic'], true))
                        ->values();
                @endphp
                <td class="min-w-64">
                    <div class="flex flex-wrap gap-1.5">
                        @forelse ($profileSummaries as $summary)
                            <x-profile-summary-pill :summary="$summary" />
                        @empty
                            <span class="text-sm text-slate-400">No profiles</span>
                        @endforelse
                    </div>
                </td>
                @break
            @case('stage')
                <td>{{ $person->recruitingStageLabel() }}</td>
                @break
            @case('recruiter')
                <td>{{ $person->recruitingProfile?->recruiter?->name ?: 'Unassigned' }}</td>
                @break
            @case('home_church')
                <td title="{{ collect([$person->homeChurch?->display_name, $person->homeChurch?->seniorPastor?->full_name])->filter()->join(' · ') }}">
                    @if ($church = $person->homeChurch)
                        <a href="{{ route('churches.show', $church) }}" hx-get="{{ route('churches.drawer', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $church->id }}" class="font-medium text-slate-700 hover:text-sky-700">{{ str($church->shortened_name)->limit(42) }}</a>
                        @if ($pastor = $church->seniorPastor)
                            <span class="text-slate-300">·</span>
                            <a href="{{ route('people.show', $pastor) }}" hx-get="{{ route('people.drawer', ['person' => $pastor, 'snapshot' => 'ministry']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $pastor->id }}" class="text-xs text-slate-500 hover:text-sky-700">{{ $pastor->full_name }}</a>
                        @endif
                    @else
                        Unassigned
                    @endif
                </td>
                @break
            @case('senior_pastor')
                <td>
                    @if ($person->homeChurch?->seniorPastor)
                        <a href="{{ route('people.show', $person->homeChurch->seniorPastor) }}" hx-get="{{ route('people.drawer', ['person' => $person->homeChurch->seniorPastor, 'snapshot' => 'ministry']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->homeChurch->seniorPastor->id }}" class="font-medium text-sky-700 hover:text-sky-800">{{ $person->homeChurch->seniorPastor->full_name }}</a>
                    @else
                        <span class="text-slate-400">N/A</span>
                    @endif
                </td>
                @break
            @case('church_address')
                @php
                    $church = $person->homeChurch;
                    $churchAddress = $church ? collect([
                        $church->address_street,
                        collect([
                            $church->address_city,
                            collect([$church->address_state, $church->address_zip])->filter()->join(' '),
                        ])->filter()->join(', '),
                    ])->filter()->join(', ') : '';
                @endphp
                <td title="{{ $churchAddress }}">{{ $churchAddress ?: 'No address' }}</td>
                @break
            @case('personal_address')
                @php
                    $personalAddress = collect([
                        $person->address_street,
                        collect([
                            $person->address_city,
                            collect([$person->address_state, $person->address_zip])->filter()->join(' '),
                        ])->filter()->join(', '),
                    ])->filter()->join(', ');
                @endphp
                <td title="{{ $personalAddress }}">{{ $personalAddress ?: 'No address' }}</td>
                @break
            @case('age')
                <td>{{ $person->age ?? 'N/A' }}</td>
                @break
            @case('hs_grad_year')
                @php
                    $hsGradYear = $person->effectiveHsGradYear();
                    $gradeHint = $hsGradYear ? ($gradYearGradeHints[(int) $hsGradYear] ?? null) : null;
                    $compactGradeHint = $gradeHint ? str($gradeHint)->replace(' grade', '')->toString() : null;
                @endphp
                <td>
                    @if ($hsGradYear)
                        <span class="whitespace-nowrap">
                            {{ $hsGradYear }}
                            @if ($compactGradeHint)
                                <span class="ml-1 text-xs font-medium text-slate-400">{{ $compactGradeHint }}</span>
                            @endif
                        </span>
                    @else
                        <span class="text-slate-400">N/A</span>
                    @endif
                </td>
                @break
            @case('grade')
                <td>{{ $person->recruitingProfile?->grade ?: 'N/A' }}</td>
                @break
            @case('gender')
                <td>{{ $person->gender ? str($person->gender)->title() : 'N/A' }}</td>
                @break
            @case('origin')
                <td>{{ $person->effectiveOrigin() ? str($person->effectiveOrigin())->replace('_', ' ')->title() : 'N/A' }}</td>
                @break
            @case('majors')
                <td title="{{ collect($person->effectiveMajorsOfInterest())->join(', ') }}">{{ str(collect($person->effectiveMajorsOfInterest())->join(', ') ?: 'N/A')->limit(44) }}</td>
                @break
            @case('tags')
                <td>
                    @php
                        $personTags = $person->tags->take(2);
                        $recruitingTags = $person->recruitingProfile?->tags?->take(2) ?? collect();
                    @endphp
                    <div class="flex flex-wrap gap-1">
                        @foreach ($personTags as $tag)
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold text-slate-700" title="Person tag">P: {{ $tag->name }}</span>
                        @endforeach
                        @foreach ($recruitingTags as $tag)
                            <span class="rounded bg-sky-100 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700" title="Recruiting tag">R: {{ $tag->name }}</span>
                        @endforeach
                        @if ($personTags->isEmpty() && $recruitingTags->isEmpty())
                            <span class="text-slate-400">N/A</span>
                        @endif
                    </div>
                </td>
                @break
            @case('email')
                <td class="text-center">
                    @if ($person->email)
                        <button type="button" x-data="{ copied: false, async copy() { await navigator.clipboard.writeText(@js($person->email)); this.copied = true; setTimeout(() => this.copied = false, 1200) } }" @click="copy()" class="group relative inline-flex h-7 w-7 items-center justify-center rounded-lg text-sky-600 transition hover:bg-sky-50 hover:text-sky-800 focus:outline-none focus:ring-2 focus:ring-sky-200" aria-label="Copy email" title="">
                            <x-lucide-mail class="h-4 w-4" />
                            <span class="pointer-events-none absolute bottom-full right-0 z-20 mb-2 hidden max-w-64 truncate whitespace-nowrap rounded-lg bg-slate-950 px-2 py-1 text-xs font-semibold text-white shadow-lg group-hover:block" x-text="copied ? 'Copied' : @js($person->email)"></span>
                        </button>
                    @endif
                </td>
                @break
            @case('phone')
                <td class="text-center">
                    @if ($person->formatted_phone)
                        <button type="button" x-data="{ copied: false, async copy() { await navigator.clipboard.writeText(@js($person->formatted_phone)); this.copied = true; setTimeout(() => this.copied = false, 1200) } }" @click="copy()" class="group relative inline-flex h-7 w-7 items-center justify-center rounded-lg text-emerald-600 transition hover:bg-emerald-50 hover:text-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-200" aria-label="Copy phone" title="">
                            <x-lucide-phone class="h-4 w-4" />
                            <span class="pointer-events-none absolute bottom-full right-0 z-20 mb-2 hidden max-w-64 truncate whitespace-nowrap rounded-lg bg-slate-950 px-2 py-1 text-xs font-semibold text-white shadow-lg group-hover:block" x-text="copied ? 'Copied' : @js($person->formatted_phone)"></span>
                        </button>
                    @endif
                </td>
                @break
            @case('last_communication')
                @php
                    $lastCommunicationAt = $person->last_communication_at ? App\Support\LocalDateTime::local($person->last_communication_at) : null;
                    $lastCommunicationType = $person->last_communication_type ? str($person->last_communication_type)->replace('_', ' ')->title()->toString() : 'Communication';
                    $lastCommunicationDateLabel = null;
                    $lastCommunicationFullLabel = null;
                    $lastCommunicationTitle = filled($person->last_communication_title ?? null) ? $person->last_communication_title : $lastCommunicationType;
                    $lastCommunicationExcerpt = filled($person->last_communication_excerpt ?? null) ? str($person->last_communication_excerpt)->squish()->toString() : null;

                    if ($lastCommunicationAt) {
                        $today = now(App\Support\LocalDateTime::timezone())->startOfDay();
                        $activityDay = $lastCommunicationAt->copy()->startOfDay();
                        $daysAgo = (int) $activityDay->diffInDays($today, false);
                        $lastCommunicationDateLabel = match (true) {
                            $daysAgo === 0 => 'Today',
                            $daysAgo === 1 => 'Yesterday',
                            $daysAgo > 1 && $daysAgo <= 60 => $daysAgo.' days ago',
                            $activityDay->year === $today->year => $lastCommunicationAt->format('M j'),
                            default => $lastCommunicationAt->format('M j, Y'),
                        };
                        $lastCommunicationFullLabel = $lastCommunicationAt->format('F j, Y g:i A');
                    }
                @endphp
                <td class="whitespace-nowrap">
                    @if ($lastCommunicationAt)
                        <a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', ['person' => $person, 'snapshot' => 'recruiting']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" data-drawer-scroll-target="person-drawer-recent-activity-card" class="group relative inline-flex items-center gap-1.5 rounded-full px-2 py-1 -ml-2 transition hover:bg-slate-100 focus:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-sky-200">
                            <span>{{ $lastCommunicationDateLabel }}</span>
                            <span class="text-slate-400">&middot;</span>
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-slate-100 text-slate-500 ring-1 ring-slate-200 transition group-hover:bg-white group-hover:text-slate-700">
                                @switch($person->last_communication_type)
                                    @case('call')
                                        <x-lucide-phone class="h-3 w-3" />
                                        @break
                                    @case('email')
                                        <x-lucide-mail class="h-3 w-3" />
                                        @break
                                    @case('text_sms')
                                        <x-lucide-message-square class="h-3 w-3" />
                                        @break
                                    @default
                                        <x-lucide-message-circle class="h-3 w-3" />
                                @endswitch
                                <span class="sr-only">{{ $lastCommunicationType }}</span>
                            </span>
                            <span class="pointer-events-none absolute left-0 top-full z-30 mt-2 hidden w-64 whitespace-normal rounded-xl border border-slate-800/10 bg-slate-950 px-3 py-2 text-left text-xs leading-5 text-white shadow-xl shadow-slate-950/20 group-hover:block group-focus:block">
                                <span class="block truncate font-semibold">{{ $lastCommunicationTitle }}</span>
                                <span class="mt-0.5 block text-[11px] font-medium text-slate-300">{{ $lastCommunicationType }}{{ $lastCommunicationFullLabel ? ' · '.$lastCommunicationFullLabel : '' }}</span>
                                @if ($lastCommunicationExcerpt)
                                    <span class="mt-1 block text-slate-200">{{ $lastCommunicationExcerpt }}{{ str($lastCommunicationExcerpt)->length() >= 180 ? '...' : '' }}</span>
                                @endif
                            </span>
                        </a>
                    @else
                        <span class="font-medium text-amber-700">Never</span>
                    @endif
                </td>
                @break
            @case('last_engagement_at')
                <td>
                    {{ $person->last_engagement_at?->format('M j, Y') ?: 'N/A' }}
                </td>
                @break
            @case('updated_at')
                <td>{{ $person->updated_at?->format('M j, Y') }}</td>
                @break
        @endswitch
    @endforeach
</tr>
