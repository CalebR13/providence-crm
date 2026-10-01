<div class="overflow-hidden rounded-lg border border-slate-100">
    <table class="min-w-full divide-y divide-slate-100 text-sm">
        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">
            <tr>
                <th class="px-3 py-2">Name</th>
                <th class="px-3 py-2">Age</th>
                <th class="px-3 py-2">Grade</th>
                <th class="px-3 py-2 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white">
            @forelse ($attendances as $attendance)
                <tr>
                    <td class="px-3 py-2">
                        @if ($attendance->person)
                            @if (auth()->user()->canViewPerson($attendance->person))
                                <a href="{{ route('people.show', $attendance->person) }}" class="font-semibold text-sky-700" title="{{ $attendance->person->full_name }}">{{ $attendance->person->last_name }}, {{ $attendance->person->first_name }}</a>
                            @else
                                <span class="font-semibold text-slate-800">{{ $attendance->person->last_name }}, {{ $attendance->person->first_name }}</span>
                            @endif
                        @else
                            N/A
                        @endif
                    </td>
                    <td class="px-3 py-2 text-slate-600">{{ $attendance->person?->age ?? 'N/A' }}</td>
                    <td class="px-3 py-2 text-slate-600">{{ $attendance->person?->recruitingProfile?->grade ?? 'N/A' }}</td>
                    <td class="px-3 py-2 text-right">
                        <button
                            type="button"
                            class="font-semibold text-slate-500 hover:text-slate-950"
                            hx-delete="{{ route('event-attendances.destroy', $attendance) }}"
                            hx-target="#event-attendance-section"
                            hx-swap="outerHTML"
                        >Remove</button>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="px-3 py-3 text-center text-slate-500">No people recorded for this church.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
