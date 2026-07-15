<x-app-layout>
    @php($canAccessRecruiting = request()->user()?->canAccessSegment('recruiting'))
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-sm uppercase tracking-[0.3em] text-sky-200/80">Overview</p>
                <h2 class="mt-2 text-3xl font-semibold text-white">Recruiting dashboard</h2>
                <p class="mt-2 max-w-2xl text-sm text-slate-300">Track church relationships, monitor recruiting activity, and keep the prospect pipeline visible in one place.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                @if ($canAccessRecruiting)
                    <x-new-record-button :href="route('recruiting.intake.create')" type="recruit" />
                @endif
                <x-new-record-button :href="route('activities.create')" type="activity" variant="dark-secondary" />
            </div>
        </div>
    </x-slot>

    <div class="crm-shell space-y-8">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="crm-panel p-6">
                <p class="crm-muted">Churches</p>
                <p class="mt-3 text-4xl font-semibold text-slate-950">{{ $stats['churches'] }}</p>
            </div>
            <div @class(['crm-panel p-6', 'block transition hover:border-sky-300 hover:bg-sky-50' => $canAccessRecruiting]) @if ($canAccessRecruiting) onclick="window.location.href = @js(route('recruiting.index', ['recruiter_ids' => [request()->user()->id]]))" role="link" tabindex="0" @endif>
                <p class="crm-muted">Assigned to Me</p>
                <p class="mt-3 text-4xl font-semibold text-slate-950">{{ $stats['assigned_to_me'] }}</p>
            </div>
            <div class="crm-panel p-6">
                <p class="crm-muted">Prospects</p>
                <p class="mt-3 text-4xl font-semibold text-slate-950">{{ $stats['prospects'] }}</p>
            </div>
        </div>

        <div>
            <section class="crm-panel p-6 sm:p-8">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Pipeline</p>
                        <h3 class="mt-2 text-2xl font-semibold text-slate-950">Prospect interest levels</h3>
                    </div>
                    <a href="{{ route('people.index') }}" class="text-sm font-semibold text-sky-700">View people</a>
                </div>

                <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-8">
                    @foreach ($pipeline as $level)
                        <div class="rounded-3xl bg-slate-950 px-5 py-6 text-white shadow-lg shadow-slate-950/10">
                            <p class="text-sm text-slate-300">{{ $level['level'] }}</p>
                            <p class="mt-3 text-4xl font-semibold">{{ $level['count'] }}</p>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <section class="crm-panel p-6 sm:p-8">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Recent</p>
                    <h3 class="mt-2 text-2xl font-semibold text-slate-950">Recently added people</h3>
                </div>
                <x-new-record-button :href="route('people.create')" variant="link" />
            </div>

            <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Roles</th>
                            <th class="px-4 py-3 font-semibold">Church</th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($recentPeople as $person)
                            <tr>
                                <td class="px-4 py-4 font-medium text-slate-950">{{ $person->full_name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ collect($person->roles)->join(', ') ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-slate-600">
                                    @if ($person->homeChurch)
                                        <p title="{{ $person->homeChurch->display_name }}">{{ $person->homeChurch->shortened_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ collect([$person->homeChurch->seniorPastor ? 'Pastor '.$person->homeChurch->seniorPastor->full_name : null, collect([$person->homeChurch->address_city, $person->homeChurch->address_state])->filter()->join(', ')])->filter()->join(' · ') }}</p>
                                    @else
                                        Unassigned
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->recruitingStageLabel('Stage N/A') ?: 'N/A' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-6 text-center text-slate-500">No people records yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
