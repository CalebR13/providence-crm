<x-app-layout>
    @php
        $sortUrl = function (string $column) use ($filters, $sort, $direction): string {
            return route('admin.settings.events.index', array_filter([
                'search' => $filters['search'],
                'active' => $filters['active'],
                'sort' => $column,
                'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc',
            ], fn ($value) => filled($value)));
        };

        $sortIndicator = fn (string $column): string => $sort === $column ? $direction : '';
    @endphp

    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Settings</h2>
            <p class="mt-2 text-sm text-slate-300">Manage CRM configuration and administrative tools.</p>
        </div>
    </x-slot>

    <x-admin.settings.layout active="events">
        @if (session('status'))
            <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm font-medium text-sky-900">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Events</p>
                        <h3 class="mt-2 text-xl font-semibold text-slate-950">Manage recurring events</h3>
                        <p class="mt-1 max-w-2xl text-sm text-slate-500">These are base events such as Youth Conference, Teen Week 1, and Old Paths. Dated yearly occurrences are created from the Events page.</p>
                    </div>
                    <form method="GET" action="{{ route('admin.settings.events.index') }}" class="grid gap-3 sm:grid-cols-[minmax(12rem,20rem)_10rem_auto]">
                        <input type="hidden" name="sort" value="{{ $sort }}">
                        <input type="hidden" name="direction" value="{{ $direction }}">
                        <input name="search" value="{{ $filters['search'] }}" class="crm-input-dense" placeholder="Search events">
                        <select name="active" class="crm-select-dense">
                            <option value="">All statuses</option>
                            <option value="yes" @selected($filters['active'] === 'yes')>Active</option>
                            <option value="no" @selected($filters['active'] === 'no')>Inactive</option>
                        </select>
                        <button type="submit" class="crm-button-secondary justify-center">Filter</button>
                    </form>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.settings.events.store') }}" hx-post="{{ route('admin.settings.events.store') }}" hx-target="#event-settings-rows" hx-swap="beforeend" hx-on::after-request="if (event.detail.successful) this.reset()" class="grid gap-3 border-b border-slate-200 bg-slate-50 px-6 py-5 lg:grid-cols-[minmax(12rem,1fr)_12rem_12rem_minmax(12rem,1fr)_auto]">
                @csrf
                <input name="name" value="{{ old('name') }}" class="crm-input-dense" placeholder="Event name" required>
                <select name="type" class="crm-select-dense" required>
                    <option value="">Type</option>
                    @foreach ($types as $type)
                        <option value="{{ $type }}" @selected(old('type') === $type)>{{ str($type)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
                <select name="target_audience" class="crm-select-dense">
                    <option value="">Audience</option>
                    @foreach ($targetAudiences as $audience)
                        <option value="{{ $audience }}" @selected(old('target_audience') === $audience)>{{ str($audience)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
                <input name="default_location" value="{{ old('default_location') }}" class="crm-input-dense" placeholder="Default location">
                <input type="hidden" name="active" value="1">
                <button type="submit" class="crm-button-primary justify-center">Add Event</button>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Event</th>
                            <th class="px-6 py-3">Type</th>
                            <th class="px-6 py-3">Audience</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3"><a href="{{ $sortUrl('years') }}" class="inline-flex items-center gap-1 hover:text-slate-800"><span>Years</span><span aria-hidden="true">{{ $sortIndicator('years') }}</span></a></th>
                            <th class="px-6 py-3"><a href="{{ $sortUrl('attendance') }}" class="inline-flex items-center gap-1 hover:text-slate-800"><span>Attendance</span><span aria-hidden="true">{{ $sortIndicator('attendance') }}</span></a></th>
                            <th class="px-6 py-3"><a href="{{ $sortUrl('updated') }}" class="inline-flex items-center gap-1 hover:text-slate-800"><span>Updated</span><span aria-hidden="true">{{ $sortIndicator('updated') }}</span></a></th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="event-settings-rows" class="divide-y divide-slate-100 bg-white">
                        @forelse ($events as $event)
                            @include('admin.settings.events._row', ['event' => $event, 'editing' => false])
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-8 text-center text-slate-500">No events match the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($events->hasPages())
                <div class="border-t border-slate-200 px-6 py-4">
                    {{ $events->links() }}
                </div>
            @endif
        </section>
    </x-admin.settings.layout>
</x-app-layout>
