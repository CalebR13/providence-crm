<div id="event-attendance-section" class="space-y-6" @if ($oob ?? false) hx-swap-oob="outerHTML" @endif>
    <div class="grid gap-4 md:grid-cols-4">
        <div class="crm-panel p-4 sm:p-5">
            <p class="crm-muted">Registered</p>
            <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $registeredCount }}</p>
        </div>
        <div class="crm-panel p-4 sm:p-5">
            <p class="crm-muted">Attended</p>
            <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $attendedCount }}</p>
        </div>
        <div class="crm-panel p-4 sm:p-5">
            <p class="crm-muted">People</p>
            <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $personCount }}</p>
        </div>
        <div class="crm-panel p-4 sm:p-5">
            <p class="crm-muted">Churches</p>
            <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $churchCount }}</p>
        </div>
    </div>

    <section class="crm-panel p-4 sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Attendance</p>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('events.show', $eventYear) }}" hx-get="{{ route('events.attendances.drawer.church', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-secondary gap-2">
                    <x-lucide-church class="h-4 w-4" />
                    <span>Add Church</span>
                </a>
                <a href="{{ route('events.show', $eventYear) }}" hx-get="{{ route('events.attendances.drawer.person', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary gap-2">
                    <x-lucide-user-plus class="h-4 w-4" />
                    <span>Add Person</span>
                </a>
            </div>
        </div>

        <div class="mt-6 overflow-visible rounded-2xl border border-slate-200">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-slate-500">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Church / Person</th>
                        <th class="px-4 py-3 font-semibold"># Attendees</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($attendanceRows as $row)
                        <tr>
                            <td class="px-4 py-4 text-slate-700">
                                @if ($row['type'] === 'church')
                                    <details>
                                        <summary
                                            class="cursor-pointer font-semibold text-sky-700 hover:underline"
                                            hx-get="{{ route('events.attendance-groups.people', [$eventYear, $row['church']]) }}"
                                            hx-target="#attendance-group-people-{{ $row['church']->id }}"
                                            hx-swap="innerHTML"
                                            hx-trigger="click once"
                                        >
                                            @if ($row['church'])
                                                <span title="{{ $row['church']->display_name }}">{{ $row['church']->shortened_name }}</span>
                                            @else
                                                Unknown church
                                            @endif
                                        </summary>

                                        <div id="attendance-group-people-{{ $row['church']->id }}" class="mt-3 rounded-xl border border-slate-200 p-3 text-sm text-slate-500">
                                            Loading people...
                                        </div>
                                    </details>
                                @elseif ($row['attendance']->person)
                                    <a href="{{ route('people.show', $row['attendance']->person) }}" class="font-semibold text-sky-700">{{ $row['attendance']->person->full_name }}</a>
                                @else
                                    N/A
                                @endif
                            </td>
                            <td class="px-4 py-4 text-slate-600">
                                @if ($row['type'] === 'church' && $row['church'])
                                    <div class="relative inline-flex items-center gap-3">
                                        <span>{{ $row['attendee_count'] }}</span>
                                        <a
                                            href="{{ route('events.show', $eventYear) }}"
                                            class="text-xs font-semibold text-sky-700 hover:text-sky-900"
                                            hx-get="{{ route('events.attendances.drawer.church', [$eventYear, 'attendance_church_id' => $row['church']->id]) }}"
                                            hx-target="#record-drawer"
                                            hx-swap="innerHTML"
                                        >Add people</a>
                                    </div>
                                @else
                                    {{ $row['attendee_count'] }}
                                @endif
                            </td>
                            <td class="px-4 py-4 text-slate-600">{{ $formatAttendanceValue($row['status']) }}</td>
                            <td class="px-4 py-4 text-right">
                                @if ($row['type'] === 'church' && $row['official_attendance'])
                                    <button
                                        type="button"
                                        class="font-semibold text-slate-500 hover:text-slate-950"
                                        hx-delete="{{ route('event-attendances.destroy', $row['official_attendance']) }}"
                                        hx-target="#event-attendance-section"
                                        hx-swap="outerHTML"
                                    >Remove church</button>
                                @elseif ($row['type'] === 'person')
                                    <button
                                        type="button"
                                        class="font-semibold text-slate-500 hover:text-slate-950"
                                        hx-delete="{{ route('event-attendances.destroy', $row['attendance']) }}"
                                        hx-target="#event-attendance-section"
                                        hx-swap="outerHTML"
                                    >Remove</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-6 text-center text-slate-500">No attendance recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="crm-panel p-4 sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Speakers</p>
            <a href="{{ route('events.show', $eventYear) }}" hx-get="{{ route('events.speakers.drawer', $eventYear) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary gap-2">
                <x-lucide-mic class="h-4 w-4" />
                <span>Add Speaker</span>
            </a>
        </div>

        <div class="mt-6 overflow-visible rounded-2xl border border-slate-200">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-slate-500">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Speaker</th>
                        <th class="px-4 py-3 font-semibold">Ministry Role</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($speakerRows as $speaker)
                        <tr>
                            <td class="px-4 py-4 text-slate-700">
                                @if ($speaker->person)
                                    <a href="{{ route('people.show', $speaker->person) }}" class="font-semibold text-sky-700">{{ $speaker->person->full_name }}</a>
                                @else
                                    N/A
                                @endif
                            </td>
                            <td class="px-4 py-4 text-slate-600">{{ $speaker->person?->ministry_role_label ?? 'N/A' }}</td>
                            <td class="px-4 py-4 text-slate-600">{{ $formatAttendanceValue($speaker->status) }}</td>
                            <td class="px-4 py-4 text-right">
                                <button
                                    type="button"
                                    class="font-semibold text-slate-500 hover:text-slate-950"
                                    hx-delete="{{ route('event-speakers.destroy', $speaker) }}"
                                    hx-target="#event-attendance-section"
                                    hx-swap="outerHTML"
                                >Remove</button>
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
</div>
