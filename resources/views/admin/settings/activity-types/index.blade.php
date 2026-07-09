<x-app-layout>
    @php
        $sortUrl = function (string $column) use ($filters, $sort, $direction): string {
            return route('admin.settings.activity-types.index', array_filter([
                'search' => $filters['search'],
                'status' => $filters['status'],
                'sort' => $column,
                'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc',
            ], fn ($value) => filled($value)));
        };

        $sortIndicator = fn (string $column): string => $sort === $column ? $direction : '';

        $clearUrl = route('admin.settings.activity-types.index', array_filter([
            'sort' => $sort,
            'direction' => $direction,
        ], fn ($value) => filled($value)));

        $hasActiveFilter = $filters['search'] !== '' || $filters['status'] !== \App\Models\ActivityType::STATUS_ACTIVE;
        $activityTypeGroups = $activityTypes->getCollection()->groupBy('category');
    @endphp

    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Settings</h2>
            <p class="mt-2 text-sm text-slate-300">Manage CRM configuration and administrative tools.</p>
        </div>
    </x-slot>

    <x-admin.settings.layout active="activity-types">
        <x-flash-message />

        @if ($errors->any())
            <div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section id="activity-type-settings-panel" class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Activities</p>
                        <h3 class="mt-2 text-xl font-semibold text-slate-950">Manage activity types</h3>
                        <p class="mt-1 max-w-2xl text-sm text-slate-500">Inactive activity types are kept for history, but hidden from new activity forms and filters.</p>
                    </div>
                    <div class="flex flex-col gap-3 lg:items-end">
                        <button type="button" hx-get="{{ route('admin.settings.activity-types.drawer.create') }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary justify-center">Add Activity Type</button>
                        <form
                            method="GET"
                            action="{{ route('admin.settings.activity-types.index') }}"
                            hx-get="{{ route('admin.settings.activity-types.index') }}"
                            hx-target="#activity-type-settings-panel"
                            hx-select="#activity-type-settings-panel"
                            hx-swap="outerHTML"
                            hx-push-url="true"
                            hx-trigger="submit, input changed delay:300ms from:input[name='search']"
                            class="grid gap-3 sm:grid-cols-[minmax(12rem,20rem)_auto]"
                        >
                            <input type="hidden" name="sort" value="{{ $sort }}">
                            <input type="hidden" name="direction" value="{{ $direction }}">
                            <input type="hidden" name="status" value="{{ $filters['status'] }}">
                            <input name="search" value="{{ $filters['search'] }}" class="crm-input-dense" placeholder="Search activity types" autocomplete="off">
                            <div class="flex flex-wrap items-center gap-2">
                                @foreach ([\App\Models\ActivityType::STATUS_ACTIVE, \App\Models\ActivityType::STATUS_INACTIVE] as $status)
                                    <button
                                        type="submit"
                                        name="status"
                                        value="{{ $status }}"
                                        class="crm-chip h-9 border transition hover:border-sky-300 hover:bg-sky-50 {{ $filters['status'] === $status ? 'border-sky-200 bg-sky-50 text-sky-700' : '' }}"
                                        aria-pressed="{{ $filters['status'] === $status ? 'true' : 'false' }}"
                                    >
                                        {{ str($status)->headline() }}
                                    </button>
                                @endforeach
                                <button
                                    type="submit"
                                    name="status"
                                    value=""
                                    class="crm-chip h-9 border transition hover:border-sky-300 hover:bg-sky-50 {{ $filters['status'] === '' ? 'border-sky-200 bg-sky-50 text-sky-700' : '' }}"
                                    aria-pressed="{{ $filters['status'] === '' ? 'true' : 'false' }}"
                                >
                                    All
                                </button>
                                @if ($hasActiveFilter)
                                    <a
                                        href="{{ $clearUrl }}"
                                        hx-get="{{ $clearUrl }}"
                                        hx-target="#activity-type-settings-panel"
                                        hx-select="#activity-type-settings-panel"
                                        hx-swap="outerHTML"
                                        hx-push-url="true"
                                        class="crm-chip h-9 border transition hover:border-slate-300 hover:bg-white"
                                    >
                                        Clear
                                    </a>
                                @endif
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Activity Type</th>
                            <th class="px-6 py-3">Description</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3">
                                <a href="{{ $sortUrl('records') }}" class="inline-flex items-center gap-1 hover:text-slate-800">
                                    <span>Records</span>
                                    <span aria-hidden="true">{{ $sortIndicator('records') }}</span>
                                </a>
                            </th>
                            <th class="px-6 py-3">
                                <a href="{{ $sortUrl('updated') }}" class="inline-flex items-center gap-1 hover:text-slate-800">
                                    <span>Updated</span>
                                    <span aria-hidden="true">{{ $sortIndicator('updated') }}</span>
                                </a>
                            </th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="activity-type-settings-rows" class="divide-y divide-slate-100 bg-white">
                        @if ($activityTypes->isEmpty())
                            <tr>
                                <td colspan="6" class="px-6 py-8 text-center text-slate-500">No activity types match the current filters.</td>
                            </tr>
                        @else
                            @foreach ($categories as $category)
                                @if ($activityTypeGroups->has($category))
                                    <tr class="bg-slate-100/80">
                                        <td colspan="6" class="px-6 py-3 text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">
                                            {{ str($category)->headline() }}
                                        </td>
                                    </tr>
                                    @foreach ($activityTypeGroups[$category] as $activityType)
                                        @include('admin.settings.activity-types._row', ['activityType' => $activityType])
                                    @endforeach
                                @endif
                            @endforeach
                        @endif
                    </tbody>
                </table>
            </div>

            @if ($activityTypes->hasPages())
                <div class="border-t border-slate-200 px-6 py-4">
                    {{ $activityTypes->links() }}
                </div>
            @endif
        </section>
    </x-admin.settings.layout>
</x-app-layout>
