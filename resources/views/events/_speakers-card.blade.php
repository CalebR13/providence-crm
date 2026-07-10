@php($activeSpeakerCount = $speakerRows->whereNotIn('status', ['cancelled', 'declined'])->count())
@php($canManageGuestSpeakers = auth()->user()?->canAccessSegment('guest_speakers'))
@php($canViewMinistry = $canViewMinistry ?? auth()->user()?->canAccessSegment('ministry'))

<section id="event-speakers-card" class="crm-panel flex flex-col p-4 sm:p-5 xl:h-0 xl:min-h-full" @if ($oob ?? false) hx-swap-oob="outerHTML" @endif>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between lg:flex-col lg:items-stretch xl:flex-row xl:items-center">
        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Speakers <span class="text-slate-500">({{ $activeSpeakerCount }})</span></p>
        @if ($canManageGuestSpeakers)
            <a href="{{ route('events.show', $eventYear) }}" hx-get="{{ route('events.speakers.drawer', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary gap-2 self-start xl:self-auto">
                <x-lucide-mic class="h-4 w-4" />
                <span>Add Speaker</span>
            </a>
        @endif
    </div>

    <div class="mt-5 min-h-0 overflow-x-auto rounded-2xl border border-slate-200 xl:flex-1 xl:overflow-y-auto">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="sticky top-0 z-10 bg-slate-50 text-slate-500">
                <tr>
                    <th class="px-4 py-3 font-semibold">Speaker</th>
                    <th class="px-4 py-3 font-semibold">Role</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 bg-white">
                @forelse ($speakerRows as $speaker)
                    @php($speakerInactive = in_array($speaker->status, ['cancelled', 'declined'], true))
                    <tr @class(['text-slate-400' => $speakerInactive])>
                        <td @class(['px-4 py-4', 'text-slate-700' => ! $speakerInactive, 'text-slate-400 line-through' => $speakerInactive])>
                            @if ($speaker->person && $canManageGuestSpeakers)
                                <a href="{{ route('events.show', $eventYear) }}" hx-get="{{ route('event-speakers.drawer', $speaker) }}" hx-target="#record-drawer" hx-swap="innerHTML" @class(['font-semibold', 'text-sky-700' => ! $speakerInactive, 'text-slate-400 line-through hover:text-slate-500' => $speakerInactive])>{{ $speaker->person->full_name }}</a>
                            @elseif ($speaker->person)
                                <span @class(['font-semibold', 'text-slate-950' => ! $speakerInactive, 'text-slate-400 line-through' => $speakerInactive])>{{ $speaker->person->full_name }}</span>
                            @else
                                N/A
                            @endif
                        </td>
                        <td @class(['px-4 py-4', 'text-slate-600' => ! $speakerInactive, 'text-slate-400 line-through' => $speakerInactive])>{{ $canViewMinistry ? ($speaker->person?->ministry_role_label ?? 'N/A') : 'N/A' }}</td>
                        <td @class(['px-4 py-4', 'text-slate-600' => ! $speakerInactive, 'text-slate-400 line-through' => $speakerInactive])>{{ $formatAttendanceValue($speaker->status) }}</td>
                        <td class="px-4 py-4 text-right">
                            @if ($canManageGuestSpeakers)
                                <button
                                    type="button"
                                    class="font-semibold text-slate-500 hover:text-slate-950"
                                    hx-delete="{{ route('event-speakers.destroy', $speaker) }}"
                                    hx-confirm="Remove this speaker?"
                                    hx-target="#event-speakers-card"
                                    hx-swap="outerHTML"
                                >Remove</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-slate-500">No speakers added yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
