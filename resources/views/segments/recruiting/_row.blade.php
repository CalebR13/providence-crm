<tr class="hover:bg-sky-50/40" data-row-id="{{ $person->id }}" data-email="{{ $person->email }}" data-name="{{ $person->full_name }}" data-primary="{{ $person->effectiveInterestLevel() ?: 'N/A' }}" data-secondary="{{ $person->homeChurch?->display_name }}" data-phone="{{ $person->formatted_phone }}" data-url="{{ route('people.show', $person) }}">
    <td><input type="checkbox" value="{{ $person->id }}" :checked="isRowSelected('{{ $person->id }}')" @click="toggleRow('{{ $person->id }}', $event.target.checked, $event)" class="row-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></td>
    @foreach ($selectedColumns as $key)
        @switch($key)
            @case('name')
                <td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', ['person' => $person, 'snapshot' => 'recruiting']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="hover:text-sky-700">{{ $person->full_name }}</a></td>
                @break
            @case('stage')
                <td>{{ $person->effectiveInterestLevel() ?: 'N/A' }}</td>
                @break
            @case('recruiter')
                <td>{{ $person->recruitingProfile?->recruiter?->name ?: 'Unassigned' }}</td>
                @break
            @case('home_church')
                <td title="{{ $person->homeChurch?->display_name }}">
                    @if ($church = $person->homeChurch)
                        <a href="{{ route('churches.show', $church) }}" hx-get="{{ route('churches.drawer', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $church->id }}" class="font-medium text-slate-700 hover:text-sky-700">{{ str($church->shortened_name)->limit(42) }}</a>
                    @else
                        Unassigned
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
                    <div class="flex gap-1">
                        @forelse ($person->tags->take(3) as $tag)
                            <span class="rounded bg-sky-100 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700">{{ $tag->name }}</span>
                        @empty
                            <span class="text-slate-400">N/A</span>
                        @endforelse
                    </div>
                </td>
                @break
            @case('email')
                <td>{{ $person->email ?: 'No email' }}</td>
                @break
            @case('phone')
                <td>{{ $person->formatted_phone ?: 'No phone' }}</td>
                @break
            @case('last_activity_date')
                <td>{{ $person->last_activity_date?->format('M j, Y') ?: 'N/A' }}</td>
                @break
            @case('updated_at')
                <td>{{ $person->updated_at?->format('M j, Y') }}</td>
                @break
        @endswitch
    @endforeach
</tr>
