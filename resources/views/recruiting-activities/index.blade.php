<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-white">Activities</h2>
                <p class="mt-1 text-xs text-slate-300">Dense activity log for visits, outreach, communications, and follow-up.</p>
            </div>
            <x-new-record-button :href="route('activities.create')" type="activity" />
        </div>
    </x-slot>

    @php
        $activeFilters = collect([
            $filters['search'] !== '' ? 'Search: '.$filters['search'] : null,
            $filters['type'] !== '' ? 'Type: '.($typeLabels[$filters['type']] ?? str($filters['type'])->replace('_', ' ')->title()) : null,
            $filters['church_id'] !== '' ? 'Church: '.($selectedChurch?->display_name ?? $filters['church_id']) : null,
            $filters['timing'] !== '' ? 'Timing: '.str($filters['timing'])->title() : null,
            $filters['has_targets'] === 'yes' ? 'Has targets' : null,
            $filters['has_targets'] === 'no' ? 'No targets' : null,
        ])->filter()->values();
    @endphp

    <div class="crm-shell crm-table-shell">
        <x-flash-message />

        <x-power-table
            rows-id="activity-rows"
            resource="activities"
            route-name="activities.index"
            :paginator="$activities"
            result-label="activities"
            all-label="All activities"
            search-placeholder="Search activities..."
            :filters="$filters"
            :active-filters="$activeFilters"
            print-title="Activities"
            print-description="Dense activity log for visits, outreach, communications, and follow-up."
            :print-filters="$activeFilters"
            :available-columns="$availableColumns"
            :selected-columns="$selectedColumns"
            :sortable-columns="$sortableColumns"
            :sort="$sort"
            :per-page="$perPage"
            :per-page-options="$perPageOptions"
            :per-page-cookie-name="$perPageCookieName"
            :preference-cookie-scope="$preferenceCookieScope"
            :density="$density"
            :density-cookie-name="$densityCookieName"
            :saved-views="$savedViews"
            :current-view="$currentView"
            :system-views="$systemViews"
            :create-url="route('activities.create')"
            :create-drawer-url="route('activities.drawer.create')"
            create-drawer-key="activities.create"
            filter-heading="Activity log"
        >
            @foreach ($activities as $activity)
                @php
                    $targetLabels = $activity->targets
                        ->map(function ($target) {
                            $model = $target->target;

                            if (! $model) {
                                return null;
                            }

                            $label = $model->display_name ?? $model->full_name ?? $model->name ?? null;

                            return $label ? collect([$label, $target->role ? str($target->role)->replace('_', ' ')->title() : null])->filter()->join(' - ') : null;
                        })
                        ->filter();
                @endphp
                <tr class="hover:bg-sky-50/40" data-row-id="{{ $activity->id }}" data-name="{{ $activity->title }}" data-primary="{{ $typeLabels[$activity->type] ?? str($activity->type)->replace('_', ' ')->title() }}" data-secondary="{{ $targetLabels->first() }}" data-url="{{ route('activities.show', $activity) }}">
                    @foreach ($selectedColumns as $key)
                        @switch($key)
                            @case('name')<td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('activities.show', $activity) }}" class="hover:text-sky-700">{{ $activity->title }}</a></td>@break
                            @case('type')<td><p>{{ $typeLabels[$activity->type] ?? str($activity->type)->replace('_', ' ')->title() }}</p><p class="mt-1 text-xs text-slate-500">{{ str($activity->category)->replace('_', ' ')->title() }}</p></td>@break
                            @case('occurred_at')<td>{{ \App\Support\LocalDateTime::format($activity->occurred_at) ?: 'N/A' }}</td>@break
                            @case('targets')
                                <td>
                                    @if ($targetLabels->isNotEmpty())
                                        {{ $targetLabels->take(3)->join(', ') }}
                                        @if ($targetLabels->count() > 3)<span class="text-xs text-slate-500">+{{ $targetLabels->count() - 3 }} more</span>@endif
                                    @else
                                        No targets
                                    @endif
                                </td>
                                @break
                            @case('source')<td>{{ $activity->source ? str($activity->source)->replace('_', ' ')->title() : 'Manual' }}</td>@break
                            @case('updated_at')<td>{{ $activity->updated_at?->format('M j, Y') }}</td>@break
                        @endswitch
                    @endforeach
                </tr>
            @endforeach

            <x-slot name="empty">No activities match the current filters.</x-slot>

            <x-slot name="filtersDrawer">
                <div class="sm:col-span-2"><x-input-label for="drawer_search" :value="'Search'" /><input id="drawer_search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Title, type, note, church, pastor, or location"></div>
                <div><x-input-label for="type" :value="'Type'" /><select id="type" name="type" class="crm-select-dense mt-1"><option value="">All types</option>@foreach ($types as $value => $label)<option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $label }}</option>@endforeach</select></div>
                <div><x-church-search-select name="church_id" label="Church" :selected="$filters['church_id']" empty-option="All churches" dense /></div>
                <div><x-input-label for="timing" :value="'Timing'" /><select id="timing" name="timing" class="crm-select-dense mt-1"><option value="">All activity</option><option value="upcoming" @selected($filters['timing'] === 'upcoming')>Upcoming</option><option value="past" @selected($filters['timing'] === 'past')>Past</option></select></div>
                <div><x-input-label for="has_targets" :value="'Targets'" /><select id="has_targets" name="has_targets" class="crm-select-dense mt-1"><option value="">All activities</option><option value="yes" @selected($filters['has_targets'] === 'yes')>Has targets</option><option value="no" @selected($filters['has_targets'] === 'no')>No targets</option></select></div>
            </x-slot>
        </x-power-table>
    </div>
</x-app-layout>
