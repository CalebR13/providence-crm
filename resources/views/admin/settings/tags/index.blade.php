<x-app-layout>
    @php
        $sortUrl = function (string $column) use ($filters, $sort, $direction): string {
            return route('admin.settings.tags.index', array_filter([
                'search' => $filters['search'],
                'status' => $filters['status'],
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

    <x-admin.settings.layout active="tags">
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
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Tags</p>
                        <h3 class="mt-2 text-xl font-semibold text-slate-950">Manage tags</h3>
                        <p class="mt-1 max-w-2xl text-sm text-slate-500">Inactive tags are kept for history, but hidden from crowded tables and lists.</p>
                    </div>
                    <form method="GET" action="{{ route('admin.settings.tags.index') }}" class="grid gap-3 sm:grid-cols-[minmax(12rem,20rem)_10rem_auto]">
                        <input type="hidden" name="sort" value="{{ $sort }}">
                        <input type="hidden" name="direction" value="{{ $direction }}">
                        <input name="search" value="{{ $filters['search'] }}" class="crm-input-dense" placeholder="Search tags or type">
                        <select name="status" class="crm-select-dense">
                            <option value="">All statuses</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ str($status)->headline() }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="crm-button-secondary justify-center">Filter</button>
                    </form>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Tag</th>
                            <th class="px-6 py-3">Type</th>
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
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($tags as $tag)
                            @include('admin.settings.tags._row', ['tag' => $tag])
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-8 text-center text-slate-500">No tags match the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($tags->hasPages())
                <div class="border-t border-slate-200 px-6 py-4">
                    {{ $tags->links() }}
                </div>
            @endif
        </section>
    </x-admin.settings.layout>
</x-app-layout>
