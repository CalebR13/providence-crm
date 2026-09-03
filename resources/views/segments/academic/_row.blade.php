<tr class="hover:bg-sky-50/40" data-row-id="{{ $person->id }}" data-email="{{ $person->email }}" data-name="{{ $person->full_name }}" data-primary="{{ App\Models\Person::studentStatusLabel($person->effectiveStudentStatus()) }}" data-secondary="{{ $person->homeChurch?->display_name }}" data-phone="{{ $person->formatted_phone }}" data-url="{{ route('people.show', $person) }}">
    <td><input type="checkbox" value="{{ $person->id }}" :checked="isRowSelected('{{ $person->id }}')" @click="toggleRow('{{ $person->id }}', $event.target.checked, $event)" class="row-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></td>
    @foreach ($selectedColumns as $key)
        @switch($key)
            @case('name')
                <td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', ['person' => $person, 'snapshot' => 'academic']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="hover:text-sky-700">{{ $person->full_name }}</a></td>
                @break
            @case('student_status')
                <td>{{ App\Models\Person::studentStatusLabel($person->effectiveStudentStatus()) }}</td>
                @break
            @case('pbc_grad_year')
                <td>{{ $person->effectivePbcGradYear() ?: 'N/A' }}</td>
                @break
            @case('major_studied')
                <td title="{{ $person->effectiveMajorStudied() }}">{{ str($person->effectiveMajorStudied() ?: 'N/A')->limit(42) }}</td>
                @break
            @case('completion_status')
                <td>{{ $person->effectiveCompletionStatus() ? str($person->effectiveCompletionStatus())->replace('_', ' ')->title() : 'N/A' }}</td>
                @break
            @case('home_church')
                <td title="{{ collect([$person->homeChurch?->display_name, $person->homeChurch?->seniorPastor?->full_name])->filter()->join(' · ') }}">
                    @if ($church = $person->homeChurch)
                        <a href="{{ route('churches.show', $church) }}" hx-get="{{ route('churches.drawer', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $church->id }}" class="font-medium text-slate-700 hover:text-sky-700">{{ str($church->shortened_name)->limit(36) }}</a>
                        @if ($pastor = $church->seniorPastor)
                            <span class="text-slate-300">·</span>
                            <a href="{{ route('people.show', $pastor) }}" hx-get="{{ route('people.drawer', ['person' => $pastor, 'snapshot' => 'ministry']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $pastor->id }}" class="text-xs text-slate-500 hover:text-sky-700">{{ $pastor->full_name }}</a>
                        @endif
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
            @case('gender')
                <td>{{ $person->gender ? str($person->gender)->title() : 'N/A' }}</td>
                @break
            @case('tags')
                <td>
                    <div class="flex max-w-72 flex-wrap gap-1">
                        @forelse (($person->academicProfile?->tags ?? collect())->take(4) as $tag)
                            <span class="rounded bg-sky-100 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700">{{ $tag->name }}</span>
                        @empty
                            <span class="text-sm text-slate-400">No tags</span>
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
            @case('last_contacted_at')
                <td>{{ $person->last_contacted_at?->format('M j, Y') ?: 'N/A' }}</td>
                @break
            @case('last_engagement_at')
                <td>{{ $person->last_engagement_at?->format('M j, Y') ?: 'N/A' }}</td>
                @break
            @case('updated_at')
                <td>{{ $person->updated_at?->format('M j, Y') }}</td>
                @break
        @endswitch
    @endforeach
</tr>
