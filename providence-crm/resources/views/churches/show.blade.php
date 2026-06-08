<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $church->name }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ collect([$church->city, $church->state])->filter()->join(', ') ?: 'Baptist church record' }}</p>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('churches.edit', $church) }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Edit</a>
                <form method="POST" action="{{ route('churches.destroy', $church) }}" onsubmit="return confirm('Delete this church?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary bg-white/10 text-white hover:bg-red-500/80">Delete</button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="crm-shell space-y-8">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="crm-muted">Pastor</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->pastor ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Location</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ collect([$church->city, $church->state])->filter()->join(', ') ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Phone</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->phone ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Email</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $church->email ?: 'N/A' }}</p>
                </div>
            </div>

            <div class="mt-8 grid gap-6 md:grid-cols-3">
                <div class="rounded-2xl bg-slate-950 px-5 py-5 text-white">
                    <p class="text-sm text-slate-300">Total visits</p>
                    <p class="mt-2 text-3xl font-semibold">{{ $church->total_visits }}</p>
                </div>
                <div class="rounded-2xl bg-slate-950 px-5 py-5 text-white">
                    <p class="text-sm text-slate-300">Latest soul-winning rating</p>
                    <p class="mt-2 text-3xl font-semibold">{{ $church->latest_soul_winning_rating ?? 'N/A' }}</p>
                </div>
                <div class="rounded-2xl bg-slate-950 px-5 py-5 text-white">
                    <p class="text-sm text-slate-300">Latest return recommendation</p>
                    <p class="mt-2 text-3xl font-semibold">{{ $church->latest_recommend_returning ?? 'N/A' }}</p>
                </div>
            </div>

            <div class="mt-8 grid gap-6 lg:grid-cols-2">
                <div>
                    <p class="crm-muted">Website</p>
                    <p class="mt-2 text-slate-700">
                        @if ($church->website)
                            <a href="{{ $church->website }}" target="_blank" class="font-semibold text-sky-700">{{ $church->website }}</a>
                        @else
                            N/A
                        @endif
                    </p>
                </div>
                <div>
                    <p class="crm-muted">Notes</p>
                    <p class="mt-2 whitespace-pre-line text-slate-700">{{ $church->notes ?: 'No notes yet.' }}</p>
                </div>
            </div>
        </div>

        <div class="grid gap-8 xl:grid-cols-2">
            <section class="crm-panel p-6 sm:p-8">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-semibold text-slate-950">Home church people</h3>
                    <a href="{{ route('people.create') }}" class="text-sm font-semibold text-sky-700">Add person</a>
                </div>
                <div class="mt-5 space-y-4">
                    @forelse ($church->homePeople as $person)
                        <div class="rounded-2xl border border-slate-200 px-4 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-slate-950">{{ $person->full_name }}</p>
                                    <p class="mt-1 text-sm text-slate-500">{{ collect($person->roles)->join(', ') ?: str($person->relationship_status)->replace('_', ' ')->title() }}{{ $person->interest_level ? ' · '.$person->interest_level : '' }}</p>
                                </div>
                                <a href="{{ route('people.show', $person) }}" class="text-sm font-semibold text-sky-700">View</a>
                            </div>
                        </div>
                    @empty
                        <p class="crm-muted">No home church people linked to this church yet.</p>
                    @endforelse
                </div>
            </section>

            <section class="crm-panel p-6 sm:p-8">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-semibold text-slate-950">Recent activities</h3>
                    <a href="{{ route('recruiting-activities.create') }}" class="text-sm font-semibold text-sky-700">Log activity</a>
                </div>
                <div class="mt-5 space-y-4">
                    @forelse ($church->recruitingActivities as $activity)
                        <div class="rounded-2xl border border-slate-200 px-4 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-slate-950">{{ $activity->name }}</p>
                                    <p class="mt-1 text-sm text-slate-500">{{ $activity->type }} · {{ $activity->date->format('M j, Y') }}</p>
                                </div>
                                <a href="{{ route('recruiting-activities.show', $activity) }}" class="text-sm font-semibold text-sky-700">View</a>
                            </div>
                        </div>
                    @empty
                        <p class="crm-muted">No activities linked to this church yet.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <div class="grid gap-8 xl:grid-cols-2">
            <section class="crm-panel p-6 sm:p-8">
                <h3 class="text-xl font-semibold text-slate-950">Current church people</h3>
                <div class="mt-5 space-y-4">
                    @forelse ($church->currentPeople as $person)
                        <div class="rounded-2xl border border-slate-200 px-4 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-slate-950">{{ $person->full_name }}</p>
                                    <p class="mt-1 text-sm text-slate-500">{{ collect($person->roles)->join(', ') ?: 'No roles assigned' }}</p>
                                </div>
                                <a href="{{ route('people.show', $person) }}" class="text-sm font-semibold text-sky-700">View</a>
                            </div>
                        </div>
                    @empty
                        <p class="crm-muted">No current church relationships recorded yet.</p>
                    @endforelse
                </div>
            </section>

            <section class="crm-panel p-6 sm:p-8">
                <h3 class="text-xl font-semibold text-slate-950">Ministry relationships</h3>
                <div class="mt-5 space-y-4">
                    @forelse ($church->ministryPeople as $person)
                        <div class="rounded-2xl border border-slate-200 px-4 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-slate-950">{{ $person->full_name }}</p>
                                    <p class="mt-1 text-sm text-slate-500">{{ collect($person->roles)->join(', ') ?: 'No roles assigned' }}</p>
                                </div>
                                <a href="{{ route('people.show', $person) }}" class="text-sm font-semibold text-sky-700">View</a>
                            </div>
                        </div>
                    @empty
                        <p class="crm-muted">No ministry relationships recorded yet.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <section class="crm-panel p-6 sm:p-8">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-xl font-semibold text-slate-950">Visit history</h3>
                    <p class="mt-1 text-sm text-slate-500">Church evaluations and tour feedback in chronological order.</p>
                </div>
            </div>

            <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Date</th>
                            <th class="px-4 py-3 font-semibold">Tour</th>
                            <th class="px-4 py-3 font-semibold">Attendance</th>
                            <th class="px-4 py-3 font-semibold">Soul Winning</th>
                            <th class="px-4 py-3 font-semibold">Return</th>
                            <th class="px-4 py-3 font-semibold">Connected People</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($church->churchVisits as $visit)
                            <tr>
                                <td class="px-4 py-4 text-slate-700">{{ $visit->visit_date->format('M j, Y') }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ str($visit->tour_group)->title() }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $visit->teenagers_in_attendance ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $visit->soul_winning_rating ?? 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $visit->recommend_returning ?? 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-700">
                                    @php($connectedPeople = App\Models\Person::whereIn('id', $visit->pbc_connected_people ?? [])->get())
                                    @if ($connectedPeople->isNotEmpty())
                                        <div class="flex flex-wrap gap-2">
                                            @foreach ($connectedPeople as $connectedPerson)
                                                <a href="{{ route('people.show', $connectedPerson) }}" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ $connectedPerson->full_name }}</a>
                                            @endforeach
                                        </div>
                                    @else
                                        {{ $visit->pbc_connection_details ?: 'None linked' }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-slate-500">No church evaluations recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-8 border-t border-slate-200 pt-8">
                <h4 class="text-lg font-semibold text-slate-950">Add church evaluation</h4>
                <form method="POST" action="{{ route('church-visits.store', $church) }}" class="mt-6 space-y-6">
                    @csrf

                    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                        <div>
                            <x-input-label for="visit_date" :value="'Visit date'" />
                            <input id="visit_date" name="visit_date" type="date" class="crm-input" value="{{ old('visit_date') }}" required>
                        </div>
                        <div>
                            <x-input-label for="tour_group" :value="'Tour group'" />
                            <select id="tour_group" name="tour_group" class="crm-select" required>
                                <option value="mens">Mens</option>
                                <option value="ladies">Ladies</option>
                            </select>
                        </div>
                        <div>
                            <x-input-label for="submitted_by" :value="'Submitted by'" />
                            <input id="submitted_by" name="submitted_by" type="text" class="crm-input" value="{{ old('submitted_by') }}">
                        </div>
                        <div>
                            <x-input-label for="teenagers_in_attendance" :value="'Teenagers in attendance'" />
                            <select id="teenagers_in_attendance" name="teenagers_in_attendance" class="crm-select">
                                <option value="">Select range</option>
                                @foreach (App\Models\ChurchVisit::TEENAGER_ATTENDANCE_OPTIONS as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="soul_winning_rating" :value="'Soul-winning rating (1-5)'" />
                            <input id="soul_winning_rating" name="soul_winning_rating" type="number" min="1" max="5" class="crm-input" value="{{ old('soul_winning_rating') }}">
                        </div>
                        <div>
                            <x-input-label for="recommend_returning" :value="'Recommend returning (0-5)'" />
                            <input id="recommend_returning" name="recommend_returning" type="number" min="0" max="5" class="crm-input" value="{{ old('recommend_returning') }}">
                        </div>
                    </div>

                    <div>
                        <label class="flex items-center gap-3 rounded-2xl border border-slate-200 px-4 py-3 text-sm font-medium text-slate-700">
                            <input type="hidden" name="pbc_connections" value="0">
                            <input type="checkbox" name="pbc_connections" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('pbc_connections'))>
                            <span>PBC connections present</span>
                        </label>
                    </div>

                    <div class="grid gap-6 lg:grid-cols-2">
                        <div>
                            <x-input-label for="pbc_connection_details" :value="'PBC connection details'" />
                            <textarea id="pbc_connection_details" name="pbc_connection_details" rows="3" class="crm-textarea">{{ old('pbc_connection_details') }}</textarea>
                        </div>
                        <div>
                            <x-input-label :value="'PBC connected people'" />
                            <div x-data="{ query: '' }" class="mt-2 rounded-2xl border border-slate-200 p-4">
                                <input x-model="query" type="text" placeholder="Search people..." class="crm-input mt-0">
                                <div class="mt-4 max-h-56 space-y-2 overflow-y-auto">
                                    @foreach ($visitPeople as $person)
                                        <label x-show="'{{ Str::lower($person->full_name) }}'.includes(query.toLowerCase())" class="flex items-center gap-3 text-sm text-slate-700">
                                            <input type="checkbox" name="pbc_connected_people[]" value="{{ $person->id }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(collect(old('pbc_connected_people', []))->contains($person->id))>
                                            <span>{{ $person->full_name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-6 lg:grid-cols-2">
                        <div>
                            <x-input-label for="other_bible_college_connections" :value="'Other Bible college connections'" />
                            <textarea id="other_bible_college_connections" name="other_bible_college_connections" rows="3" class="crm-textarea">{{ old('other_bible_college_connections') }}</textarea>
                        </div>
                        <div>
                            <x-input-label :value="'Provided by church'" />
                            <div class="mt-2 rounded-2xl border border-slate-200 p-4 space-y-2">
                                @foreach (App\Models\ChurchVisit::PROVIDED_BY_CHURCH_OPTIONS as $option)
                                    <label class="flex items-center gap-3 text-sm text-slate-700">
                                        <input type="checkbox" name="provided_by_church[]" value="{{ $option }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(collect(old('provided_by_church', []))->contains($option))>
                                        <span>{{ $option }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-6 lg:grid-cols-3">
                        <div>
                            <x-input-label for="differences_from_standards" :value="'Differences from standards'" />
                            <textarea id="differences_from_standards" name="differences_from_standards" rows="4" class="crm-textarea">{{ old('differences_from_standards') }}</textarea>
                        </div>
                        <div>
                            <x-input-label for="notes_for_future_visits" :value="'Notes for future visits'" />
                            <textarea id="notes_for_future_visits" name="notes_for_future_visits" rows="4" class="crm-textarea">{{ old('notes_for_future_visits') }}</textarea>
                        </div>
                    </div>

                    <button type="submit" class="crm-button-primary">Save evaluation</button>
                </form>
            </div>
        </section>
    </div>
</x-app-layout>
