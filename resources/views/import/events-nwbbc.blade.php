<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Data Import</h2>
            <p class="mt-2 text-sm text-slate-300">Sync finalized event attendance from events.nwbbc.com.</p>
        </div>
    </x-slot>

    <x-import.layout active="events-nwbbc">
        <section class="crm-panel p-6 sm:p-8">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h3 class="text-xl font-semibold text-slate-950">events.nwbbc.com Sync</h3>
                    <p class="mt-2 max-w-3xl text-sm text-slate-500">Load finalized production events, choose the events to sync, then import attendance history into NW Bridge.</p>
                </div>
                <div @class([
                    'rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em]',
                    'bg-emerald-100 text-emerald-700' => $eventsNwbbcConfigured,
                    'bg-rose-100 text-rose-700' => ! $eventsNwbbcConfigured,
                ])>
                    {{ $eventsNwbbcConfigured ? 'Configured' : 'Missing API Key' }}
                </div>
            </div>

            @if (! $eventsNwbbcConfigured)
                <div class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                    <p class="font-semibold">EVENTS_NWBBC_API_KEY is not configured.</p>
                    <p class="mt-1">Set EVENTS_NWBBC_URL and EVENTS_NWBBC_API_KEY before loading events from production.</p>
                </div>
            @endif

            <div class="mt-6 flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                <form method="POST" action="{{ route('import.events-nwbbc.load') }}">
                    @csrf
                    <button type="submit" class="crm-button-secondary bg-white">{{ count($eventsNwbbcEvents) ? 'Refresh production events' : 'Load production events' }}</button>
                </form>
                <p class="text-sm text-slate-500">Loaded events stay in this session. Status updates below refresh without reloading this list.</p>
            </div>

            @if (($result['tab'] ?? null) === 'events-nwbbc')
                <div @class([
                    'mt-6 rounded-2xl border p-4 text-sm',
                    'border-emerald-200 bg-emerald-50 text-emerald-900' => ($result['status'] ?? null) === 'success',
                    'border-amber-200 bg-amber-50 text-amber-900' => ($result['status'] ?? null) === 'queued',
                    'border-rose-200 bg-rose-50 text-rose-900' => in_array(($result['status'] ?? null), ['error', 'canceled'], true),
                ])>
                    <p class="font-semibold">
                        @if (($result['status'] ?? null) === 'queued')
                            {{ ($result['mode'] ?? null) === 'dry-run' ? 'events.nwbbc.com dry run queued' : 'events.nwbbc.com sync queued' }}
                        @else
                            events.nwbbc.com result
                        @endif
                    </p>
                    <p class="mt-1">{{ $result['output'] ?? 'No output captured.' }}</p>
                </div>
            @endif

            @if (count($eventsNwbbcEvents))
                @php
                    $eventsNwbbcEventIds = collect($eventsNwbbcEvents)->map(fn ($event) => (string) data_get($event, 'id'))->filter()->values();
                    $eventsNwbbcNewEventIds = $eventsNwbbcEventIds->reject(fn (string $eventfulId) => in_array($eventfulId, $eventsNwbbcLinkedEventIds, true))->values();
                @endphp
                <form
                    method="POST"
                    class="mt-8"
                    x-data='{
                        selected: [],
                        allIds: {{ Js::from($eventsNwbbcEventIds->all()) }},
                        newIds: {{ Js::from($eventsNwbbcNewEventIds->all()) }},
                        selectedCount() { return this.selected.length; },
                        selectedLabel() { return `${this.selectedCount()} ${this.selectedCount() === 1 ? "event" : "events"} selected`; },
                        allVisibleSelected() { return this.allIds.length > 0 && this.allIds.every((id) => this.selected.includes(String(id))); },
                        toggleAll(checked) { this.selected = checked ? this.allIds.map((id) => String(id)) : []; },
                        selectNew() { this.selected = this.newIds.map((id) => String(id)); },
                    }'
                    x-effect="$refs.selectAll && ($refs.selectAll.indeterminate = selected.length > 0 && ! allVisibleSelected())"
                >
                    @csrf
                    <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                        <div>
                            <h4 class="text-lg font-semibold text-slate-950">Production Events</h4>
                            <p class="mt-1 text-sm text-slate-500">Select one or more events, then create a dry run{{ $eventsNwbbcUsesV2 ? ' and apply approved decisions from its run drawer' : ' or sync them' }}.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-slate-600" x-text="selectedLabel()">0 events selected</span>
                            <button type="button" class="crm-button-secondary" @click="selectNew()" @disabled($eventsNwbbcNewEventIds->isEmpty())>Select new</button>
                            <button type="button" class="crm-button-secondary" @click="selected = []" :disabled="selectedCount() === 0">Clear</button>
                            <button type="submit" formaction="{{ route('import.events-nwbbc.dry-run') }}" class="crm-button-secondary" :disabled="selectedCount() === 0" :class="selectedCount() === 0 ? 'cursor-not-allowed opacity-50' : ''">Dry run selected</button>
                            @unless ($eventsNwbbcUsesV2)
                                <button type="submit" formaction="{{ route('import.events-nwbbc.process') }}" class="crm-button-primary" :disabled="selectedCount() === 0" :class="selectedCount() === 0 ? 'cursor-not-allowed opacity-50' : ''" onclick="return confirm('Sync selected events from events.nwbbc.com now? Run a dry run first if you need to review changes.');">Sync selected</button>
                            @endunless
                        </div>
                    </div>
                    <div class="mt-4 overflow-x-auto rounded-2xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-xs uppercase tracking-[0.08em] text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 font-semibold">
                                        <label class="flex items-center gap-2">
                                            <input x-ref="selectAll" type="checkbox" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" :checked="allVisibleSelected()" @change="toggleAll($event.target.checked)">
                                            <span>Select</span>
                                        </label>
                                    </th>
                                    <th class="px-4 py-3 font-semibold">Event</th>
                                    <th class="px-4 py-3 font-semibold">Date</th>
                                    <th class="px-4 py-3 font-semibold">Registered</th>
                                    <th class="px-4 py-3 font-semibold">Checked In</th>
                                    <th class="px-4 py-3 font-semibold">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @foreach ($eventsNwbbcEvents as $event)
                                    @php
                                        $eventfulId = (string) data_get($event, 'id');
                                        $isLinked = in_array($eventfulId, $eventsNwbbcLinkedEventIds, true);
                                    @endphp
                                    <tr class="hover:bg-sky-50/50" :class="selected.includes(@js($eventfulId)) ? 'bg-sky-50/70' : ''">
                                        <td class="px-4 py-4">
                                            <input id="events-nwbbc-event-{{ $loop->index }}" type="checkbox" name="event_ids[]" value="{{ $eventfulId }}" x-model="selected" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        </td>
                                        <td class="px-4 py-4">
                                            <label for="events-nwbbc-event-{{ $loop->index }}" class="cursor-pointer font-semibold text-slate-950">{{ data_get($event, 'name', data_get($event, 'title')) }}</label>
                                            <p class="mt-1 text-xs text-slate-500">Eventful #{{ $eventfulId }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-4 text-slate-700">
                                            {{ data_get($event, 'starts_at', data_get($event, 'starts_on')) ? \App\Support\LocalDateTime::format(data_get($event, 'starts_at', data_get($event, 'starts_on')), 'M j, Y') : 'Unscheduled' }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-4 font-medium text-slate-700">
                                            {{ number_format((int) data_get($event, 'registree_count', 0)) }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-4 font-medium text-slate-700">
                                            {{ number_format((int) data_get($event, 'checkin_count', 0)) }}
                                        </td>
                                        <td class="px-4 py-4">
                                            <span @class([
                                                'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold uppercase tracking-[0.14em]',
                                                'bg-emerald-100 text-emerald-700' => $isLinked,
                                                'bg-slate-100 text-slate-700' => ! $isLinked,
                                            ])>{{ $isLinked ? 'Linked' : 'New' }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </form>
            @else
                <div class="mt-8 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center">
                    <x-lucide-calendar-sync class="mx-auto h-8 w-8 text-slate-400" />
                    <h4 class="mt-3 text-lg font-semibold text-slate-950">Load events to start a sync</h4>
                    <p class="mx-auto mt-2 max-w-xl text-sm text-slate-500">Production events are loaded into your current session so you can choose exactly what to dry run or sync.</p>
                </div>
            @endif
        </section>

        @if ($eventsNwbbcLinkedEventYears->isNotEmpty())
            <section class="crm-panel p-6 sm:p-8">
                <h3 class="text-lg font-semibold text-slate-950">Linked Events</h3>
                <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500">
                            <tr>
                                <th class="px-4 py-3 font-semibold">NW Bridge Event</th>
                                <th class="px-4 py-3 font-semibold">Eventful ID</th>
                                <th class="px-4 py-3 font-semibold">Last Synced</th>
                                <th class="px-4 py-3 font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($eventsNwbbcLinkedEventYears as $row)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-4 font-semibold text-slate-950">{{ $row['event_year']->display_name }}</td>
                                    <td class="px-4 py-4 text-slate-700">#{{ $row['eventful_id'] }}</td>
                                    <td class="px-4 py-4 text-slate-700">{{ \App\Support\LocalDateTime::format($row['reference']->last_synced_at, 'M j, g:i A') ?? 'Not recorded' }}</td>
                                    <td class="px-4 py-4">
                                        <form method="POST" action="{{ route($eventsNwbbcUsesV2 ? 'import.events-nwbbc.dry-run' : 'import.events-nwbbc.process') }}" @unless ($eventsNwbbcUsesV2) onsubmit="return confirm('Sync {{ $row['event_year']->display_name }} from events.nwbbc.com now?');" @endunless>
                                            @csrf
                                            <input type="hidden" name="event_ids[]" value="{{ $row['eventful_id'] }}">
                                            <button type="submit" class="crm-button-secondary">{{ $eventsNwbbcUsesV2 ? 'Create dry run' : 'Sync now' }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @include('import._events-nwbbc-runs')
    </x-import.layout>
</x-app-layout>
