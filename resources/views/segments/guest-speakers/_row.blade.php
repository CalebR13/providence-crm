@php
    $usedStatuses = ['confirmed', 'pending'];
    $usedSpeakers = $person->eventSpeakers->filter(fn ($speaker) => in_array($speaker->status, $usedStatuses, true));
    $allSpeakers = $person->eventSpeakers->sortByDesc(fn ($speaker) => $speaker->eventYear?->year ?? 0)->values();
    $latestUsedSpeaker = $usedSpeakers->sortByDesc(fn ($speaker) => $speaker->eventYear?->year ?? 0)->first();
    $yearsSpoken = $usedSpeakers->pluck('eventYear.year')->filter()->unique()->sortDesc()->values();
    $statusClasses = [
        'confirmed' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        'pending' => 'border-amber-200 bg-amber-50 text-amber-800',
        'potential' => 'border-sky-200 bg-sky-50 text-sky-800',
        'declined' => 'border-red-200 bg-red-50 text-red-700',
        'cancelled' => 'border-slate-200 bg-slate-50 text-slate-500',
    ];
@endphp

<tr class="hover:bg-sky-50/40" data-row-id="{{ $person->id }}" data-email="{{ $person->email }}" data-name="{{ $person->full_name }}" data-primary="{{ $person->ministry_role_label ?: 'N/A' }}" data-secondary="{{ $latestUsedSpeaker?->eventYear?->display_name }}" data-phone="{{ $person->formatted_phone }}" data-url="{{ route('people.show', $person) }}">
    <td><input type="checkbox" value="{{ $person->id }}" :checked="isRowSelected('{{ $person->id }}')" @click="toggleRow('{{ $person->id }}', $event.target.checked, $event)" class="row-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></td>
    @foreach ($selectedColumns as $key)
        @switch($key)
            @case('name')
                <td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('people.show', $person) }}" hx-get="{{ route('people.drawer', ['person' => $person, 'snapshot' => 'guest-speaker']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->id }}" class="hover:text-sky-700">{{ $person->full_name }}</a></td>
                @break
            @case('ministry_role')
                <td>{{ $person->ministry_role_label ?: 'N/A' }}</td>
                @break
            @case('home_church')
                <td title="{{ $person->homeChurch?->display_name }}">
                    @if ($person->homeChurch)
                        <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="font-medium text-slate-700 hover:text-sky-700">{{ str($person->homeChurch->shortened_name)->limit(36) }}</a>
                    @else
                        Unassigned
                    @endif
                </td>
                @break
            @case('gender')
                <td>{{ $person->gender ? str($person->gender)->title() : 'N/A' }}</td>
                @break
            @case('pbc_grad_year')
                <td>{{ $person->effectivePbcGradYear() ?: 'N/A' }}</td>
                @break
            @case('event_count')
                <td>{{ $person->used_event_count ?? $usedSpeakers->count() }}</td>
                @break
            @case('years_spoken')
                <td>
                    <div class="flex max-w-56 flex-wrap gap-1">
                        @forelse ($yearsSpoken as $year)
                            <span class="rounded-full border border-slate-200 bg-white px-2 py-0.5 text-xs font-semibold text-slate-700">{{ $year }}</span>
                        @empty
                            <span class="text-sm text-slate-400">None</span>
                        @endforelse
                    </div>
                </td>
                @break
            @case('first_year')
                <td>{{ $person->first_used_year ?: 'N/A' }}</td>
                @break
            @case('most_recent_year')
                <td>{{ $person->most_recent_used_year ?: 'N/A' }}</td>
                @break
            @case('most_recent_event')
                <td>{{ $latestUsedSpeaker?->eventYear?->display_name ?: 'N/A' }}</td>
                @break
            @case('events')
                <td>
                    <div class="flex max-w-lg flex-wrap gap-1.5">
                        @forelse ($allSpeakers->take(8) as $speaker)
                            <span class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-semibold {{ $statusClasses[$speaker->status] ?? 'border-slate-200 bg-slate-50 text-slate-600' }}">
                                <span>{{ $speaker->eventYear?->display_name ?? 'N/A' }}</span>
                                <span class="text-[10px] uppercase tracking-[0.12em] opacity-70">{{ str($speaker->status)->replace('_', ' ')->title() }}</span>
                            </span>
                        @empty
                            <span class="text-sm text-slate-400">No events</span>
                        @endforelse
                        @if ($allSpeakers->count() > 8)
                            <span class="rounded-full border border-slate-200 bg-white px-2 py-0.5 text-xs font-semibold text-slate-500">+{{ $allSpeakers->count() - 8 }}</span>
                        @endif
                    </div>
                </td>
                @break
            @case('preferences')
                <td title="{{ collect([$person->guestSpeakerProfile?->snack_preferences, $person->guestSpeakerProfile?->shirt_size ? 'Shirt: '.$person->guestSpeakerProfile->shirt_size : null])->filter()->join(' | ') }}">
                    {{ str(collect([$person->guestSpeakerProfile?->snack_preferences, $person->guestSpeakerProfile?->shirt_size ? 'Shirt: '.$person->guestSpeakerProfile->shirt_size : null])->filter()->join(' | ') ?: 'N/A')->limit(44) }}
                </td>
                @break
            @case('email')
                <td>{{ $person->email ?: 'No email' }}</td>
                @break
            @case('phone')
                <td>{{ $person->formatted_phone ?: 'No phone' }}</td>
                @break
            @case('updated_at')
                <td>{{ $person->updated_at?->format('M j, Y') }}</td>
                @break
        @endswitch
    @endforeach
</tr>
