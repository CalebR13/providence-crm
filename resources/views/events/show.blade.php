<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $event->name }}</h2>
                <p class="mt-2 text-sm text-slate-300">
                    {{ str($event->type)->replace('_', ' ')->title() }}
                    @if ($event->target_audience)
                        · {{ str($event->target_audience)->replace('_', ' ')->title() }}
                    @endif
                </p>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('events.edit', $event) }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Edit</a>
                <form method="POST" action="{{ route('events.destroy', $event) }}" onsubmit="return confirm('Delete this event?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary bg-white/10 text-white hover:bg-red-500/80">Delete</button>
                </form>
            </div>
        </div>
    </x-slot>

    @php
        $attendances = $event->years->flatMap->attendances->sortByDesc(fn ($attendance) => sprintf('%04d-%s', $attendance->eventYear?->year ?? 0, $attendance->created_at));
    @endphp

    <div class="crm-shell space-y-8">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="crm-muted">Type</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ str($event->type)->replace('_', ' ')->title() }}</p>
                </div>
                <div>
                    <p class="crm-muted">Target Audience</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $event->target_audience ? str($event->target_audience)->replace('_', ' ')->title() : 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Default Location</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $event->default_location ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Status</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $event->active ? 'Active' : 'Inactive' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Event Years</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $event->years->count() }}</p>
                </div>
                <div>
                    <p class="crm-muted">Attendance Records</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $attendances->count() }}</p>
                </div>
                <div>
                    <p class="crm-muted">Source</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $event->source ?: 'manual' }}</p>
                </div>
            </div>
        </div>

        <section class="grid gap-8 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <div class="crm-panel p-6 sm:p-8">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Event Years</p>
                <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500">
                            <tr>
                                <th class="px-4 py-3 font-semibold">Year</th>
                                <th class="px-4 py-3 font-semibold">Dates</th>
                                <th class="px-4 py-3 font-semibold">Location</th>
                                <th class="px-4 py-3 font-semibold">Status</th>
                                <th class="px-4 py-3 font-semibold">Attendance</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @forelse ($event->years as $year)
                                <tr>
                                    <td class="px-4 py-4 font-semibold text-slate-950">{{ $year->display_name }}</td>
                                    <td class="px-4 py-4 text-slate-600">
                                        {{ optional($year->starts_at)->format('M j, Y') ?: 'N/A' }}
                                        @if ($year->ends_at)
                                            - {{ $year->ends_at->format('M j, Y') }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-slate-600">{{ $year->location ?: $event->default_location ?: 'N/A' }}</td>
                                    <td class="px-4 py-4 text-slate-600">{{ str($year->status)->replace('_', ' ')->title() }}</td>
                                    <td class="px-4 py-4 text-slate-600">{{ $year->attendances->count() }}</td>
                                    <td class="px-4 py-4 text-right">
                                        <form method="POST" action="{{ route('event-years.destroy', $year) }}" onsubmit="return confirm('Remove this event year?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="font-semibold text-red-600">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-6 text-center text-slate-500">No years added yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <form method="POST" action="{{ route('events.years.store', $event) }}" class="h-fit rounded-2xl border border-slate-200 bg-slate-50 p-5">
                @csrf
                <p class="text-sm font-semibold text-slate-950">Add event year</p>
                <div class="mt-5 space-y-5">
                    <div>
                        <x-input-label for="year" :value="'Year'" />
                        <input id="year" name="year" type="number" min="1900" max="2100" value="{{ old('year', now()->year) }}" class="crm-input" required>
                        <x-input-error :messages="$errors->get('year')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="name" :value="'Display name'" />
                        <input id="name" name="name" type="text" value="{{ old('name') }}" class="crm-input" placeholder="Youth Conference 2026">
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="starts_at" :value="'Starts at'" />
                        <input id="starts_at" name="starts_at" type="datetime-local" value="{{ old('starts_at') }}" class="crm-input">
                        <x-input-error :messages="$errors->get('starts_at')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="ends_at" :value="'Ends at'" />
                        <input id="ends_at" name="ends_at" type="datetime-local" value="{{ old('ends_at') }}" class="crm-input">
                        <x-input-error :messages="$errors->get('ends_at')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="location" :value="'Location'" />
                        <input id="location" name="location" type="text" value="{{ old('location', $event->default_location) }}" class="crm-input">
                        <x-input-error :messages="$errors->get('location')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="status" :value="'Status'" />
                        <select id="status" name="status" class="crm-select" required>
                            @foreach ($yearStatuses as $status)
                                <option value="{{ $status }}" @selected(old('status', 'planned') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('status')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="source" :value="'Source'" />
                        <input id="source" name="source" type="text" value="{{ old('source', 'manual') }}" class="crm-input">
                        <x-input-error :messages="$errors->get('source')" class="mt-2" />
                    </div>
                </div>
                <button type="submit" class="crm-button-primary mt-5">Add year</button>
            </form>
        </section>

        <section class="crm-panel p-6 sm:p-8">
            <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_24rem]">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Attendance</p>
                    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 font-semibold">Year</th>
                                    <th class="px-4 py-3 font-semibold">Person</th>
                                    <th class="px-4 py-3 font-semibold">Church</th>
                                    <th class="px-4 py-3 font-semibold">Status</th>
                                    <th class="px-4 py-3 font-semibold">Role</th>
                                    <th class="px-4 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @forelse ($attendances as $attendance)
                                    <tr>
                                        <td class="px-4 py-4 font-semibold text-slate-700">{{ $attendance->eventYear?->year ?: 'N/A' }}</td>
                                        <td class="px-4 py-4 text-slate-700">
                                            @if ($attendance->person)
                                                <a href="{{ route('people.show', $attendance->person) }}" class="font-semibold text-sky-700">{{ $attendance->person->full_name }}</a>
                                            @else
                                                N/A
                                            @endif
                                        </td>
                                        <td class="px-4 py-4 text-slate-700">
                                            @if ($attendance->church)
                                                <a href="{{ route('churches.show', $attendance->church) }}" class="font-semibold text-sky-700" title="{{ $attendance->church->display_name }}">{{ $attendance->church->shortened_name }}</a>
                                            @else
                                                N/A
                                            @endif
                                        </td>
                                        <td class="px-4 py-4 text-slate-600">{{ str($attendance->status)->replace('_', ' ')->title() }}</td>
                                        <td class="px-4 py-4 text-slate-600">{{ str($attendance->role)->replace('_', ' ')->title() }}</td>
                                        <td class="px-4 py-4 text-right">
                                            <form method="POST" action="{{ route('event-attendances.destroy', $attendance) }}" onsubmit="return confirm('Remove this attendance record?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="font-semibold text-red-600">Remove</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-4 py-6 text-center text-slate-500">No attendance recorded yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <form method="POST" action="{{ route('events.attendances.store', $event) }}" class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                    @csrf
                    <p class="text-sm font-semibold text-slate-950">Add attendance</p>
                    <p class="mt-1 text-sm text-slate-600">Select a year plus a person, a church, or both.</p>

                    <div class="mt-5 space-y-5">
                        <div>
                            <x-input-label for="event_year_id" :value="'Event year'" />
                            <select id="event_year_id" name="event_year_id" class="crm-select" required>
                                <option value="">Select year</option>
                                @foreach ($event->years as $year)
                                    <option value="{{ $year->id }}" @selected(old('event_year_id') == $year->id)>{{ $year->display_name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('event_year_id')" class="mt-2" />
                        </div>

                        <x-person-search-select name="person_id" label="Person" :selected="old('person_id')" empty-option="No person selected" />
                        <x-church-search-select name="church_id" label="Church" :selected="old('church_id')" empty-option="No church selected" />

                        <div>
                            <x-input-label for="attendance_status" :value="'Status'" />
                            <select id="attendance_status" name="status" class="crm-select" required>
                                @foreach ($statuses as $status)
                                    <option value="{{ $status }}" @selected(old('status', 'attended') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('status')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="role" :value="'Role'" />
                            <select id="role" name="role" class="crm-select" required>
                                @foreach ($roles as $role)
                                    <option value="{{ $role }}" @selected(old('role', 'attendee') === $role)>{{ str($role)->replace('_', ' ')->title() }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('role')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="occurred_at" :value="'Occurred at'" />
                            <input id="occurred_at" name="occurred_at" type="datetime-local" value="{{ old('occurred_at') }}" class="crm-input">
                            <x-input-error :messages="$errors->get('occurred_at')" class="mt-2" />
                        </div>
                    </div>

                    <button type="submit" class="crm-button-primary mt-5" @disabled($event->years->isEmpty())>Add attendance</button>
                </form>
            </div>
        </section>
    </div>
</x-app-layout>
