<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-sm uppercase tracking-[0.3em] text-sky-200/80">Overview</p>
                <h2 class="mt-2 text-3xl font-semibold text-white">Recruiting dashboard</h2>
                <p class="mt-2 max-w-2xl text-sm text-slate-300">Track church relationships, monitor recruiting activity, and keep the prospect pipeline visible in one place.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('people.create') }}" class="crm-button-primary">Add person</a>
                <a href="{{ route('recruiting-activities.create') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Log activity</a>
            </div>
        </div>
    </x-slot>

    <div class="crm-shell space-y-8">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="crm-panel p-6">
                <p class="crm-muted">Churches</p>
                <p class="mt-3 text-4xl font-semibold text-slate-950">{{ $stats['churches'] }}</p>
            </div>
            <div class="crm-panel p-6">
                <p class="crm-muted">People</p>
                <p class="mt-3 text-4xl font-semibold text-slate-950">{{ $stats['people'] }}</p>
            </div>
            <div class="crm-panel p-6">
                <p class="crm-muted">Prospects</p>
                <p class="mt-3 text-4xl font-semibold text-slate-950">{{ $stats['prospects'] }}</p>
            </div>
            <div class="crm-panel p-6">
                <p class="crm-muted">Activities</p>
                <p class="mt-3 text-4xl font-semibold text-slate-950">{{ $stats['activities'] }}</p>
            </div>
        </div>

        <div class="grid gap-8 xl:grid-cols-[1.4fr_1fr]">
            <section class="crm-panel p-6 sm:p-8">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Pipeline</p>
                        <h3 class="mt-2 text-2xl font-semibold text-slate-950">Prospect recruiting stages</h3>
                    </div>
                    <a href="{{ route('people.index') }}" class="text-sm font-semibold text-sky-700">View people</a>
                </div>

                <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-8">
                    @foreach ($pipeline as $stage)
                        <div class="rounded-3xl bg-slate-950 px-5 py-6 text-white shadow-lg shadow-slate-950/10">
                            <p class="text-sm text-slate-300">{{ str($stage['status'])->replace('_', ' ')->title() }}</p>
                            <p class="mt-3 text-4xl font-semibold">{{ $stage['count'] }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="crm-panel p-6 sm:p-8">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Upcoming</p>
                        <h3 class="mt-2 text-2xl font-semibold text-slate-950">Recruiting activities</h3>
                    </div>
                    <a href="{{ route('recruiting-activities.index') }}" class="text-sm font-semibold text-sky-700">View all</a>
                </div>

                <div class="mt-6 space-y-4">
                    @forelse ($upcomingActivities as $activity)
                        <div class="rounded-2xl border border-slate-200 px-4 py-4">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-slate-950">{{ $activity->name }}</p>
                                    <p class="mt-1 text-sm text-slate-500">{{ $activity->type }} · {{ $activity->date->format('M j, Y') }}</p>
                                </div>
                                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ $activity->church?->name ?? 'No church linked' }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="crm-muted">No recruiting activities recorded yet.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <section class="crm-panel p-6 sm:p-8">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Recent</p>
                    <h3 class="mt-2 text-2xl font-semibold text-slate-950">Recently added people</h3>
                </div>
                <a href="{{ route('people.create') }}" class="text-sm font-semibold text-sky-700">Add new</a>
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
                                <td class="px-4 py-4 text-slate-600">{{ $person->church?->name ?? 'Unassigned' }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $person->recruiting_status ? str($person->recruiting_status)->replace('_', ' ')->title() : 'N/A' }}</td>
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
