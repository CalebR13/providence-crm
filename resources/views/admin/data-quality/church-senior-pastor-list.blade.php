<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-sky-300">Data Quality / Churches</p>
                <h2 class="mt-2 text-3xl font-semibold text-white">{{ $title }}</h2>
                <p class="mt-2 max-w-3xl text-sm text-slate-300">Review the evidence for each missing canonical link, then link a candidate or record why the church should remain without a senior pastor.</p>
            </div>
            <a href="{{ route('admin.data-quality.index') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Back to Data Quality</a>
        </div>
    </x-slot>

    <div class="crm-shell space-y-4">
        @include('admin.data-quality._tabs', ['tabs' => $tabs])

        @if (session('status'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <p class="font-semibold">The review could not be saved.</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="crm-panel p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Unresolved</p>
                <p class="mt-2 text-3xl font-semibold text-slate-950">{{ number_format($unresolvedCount) }}</p>
                <p class="mt-1 text-sm text-slate-500">Default review queue</p>
            </div>
            <div class="crm-panel p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Reviewed</p>
                <p class="mt-2 text-3xl font-semibold text-slate-950">{{ number_format($reviewedCount) }}</p>
                <p class="mt-1 text-sm text-slate-500">Deferred or marked no current pastor</p>
            </div>
            <div class="crm-panel p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Showing</p>
                <p class="mt-2 text-3xl font-semibold text-slate-950">{{ number_format($churches->total()) }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $reviewFilter === 'all' ? 'All missing links' : str($reviewFilter)->title().' records' }}</p>
            </div>
        </div>

        <div class="crm-panel p-5">
            <form method="GET" action="{{ route('admin.data-quality.show', 'churches-without-pastor') }}" class="grid gap-3 md:grid-cols-4">
                <div class="md:col-span-2">
                    <label for="church-review-search" class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Search</label>
                    <input id="church-review-search" name="search" value="{{ $filters['search'] }}" class="crm-input-dense mt-1" placeholder="Church, city, state, legacy pastor, email, or phone">
                </div>
                <div>
                    <label for="church-review-status" class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Review status</label>
                    <select id="church-review-status" name="review" class="crm-select-dense mt-1">
                        <option value="unresolved" @selected($reviewFilter === 'unresolved')>Unresolved</option>
                        <option value="reviewed" @selected($reviewFilter === 'reviewed')>Reviewed</option>
                        <option value="all" @selected($reviewFilter === 'all')>All records</option>
                    </select>
                </div>
                <div>
                    <label for="church-review-state" class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">State</label>
                    <input id="church-review-state" name="state" value="{{ $filters['state'] }}" maxlength="2" class="crm-input-dense mt-1 uppercase" placeholder="All states">
                </div>
                <div>
                    <label for="church-review-people" class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Home people</label>
                    <select id="church-review-people" name="has_people" class="crm-select-dense mt-1">
                        <option value="">All churches</option>
                        <option value="yes" @selected($filters['has_people'] === 'yes')>Has people</option>
                        <option value="no" @selected($filters['has_people'] === 'no')>No people</option>
                    </select>
                </div>
                <div class="flex items-end gap-2 md:col-span-3">
                    <button type="submit" class="crm-button-primary">Apply filters</button>
                    <a href="{{ route('admin.data-quality.show', 'churches-without-pastor') }}" class="crm-button-secondary">Clear</a>
                </div>
            </form>
        </div>

        <div class="crm-panel p-4 sm:p-6">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-slate-950">{{ $churches->total() === 0 ? 'No matching records' : number_format($churches->firstItem()).'-'.number_format($churches->lastItem()).' of '.number_format($churches->total()).' records' }}</p>
                    <p class="mt-1 text-sm text-slate-500">Link actions clear legacy pastor text and create the compatible current affiliation.</p>
                </div>
                <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">Canonical link missing</span>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-200">
                <table class="min-w-[1180px] divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Church</th>
                            <th class="px-4 py-3 font-semibold">Legacy/source</th>
                            <th class="px-4 py-3 font-semibold">Candidates and evidence</th>
                            <th class="px-4 py-3 font-semibold">Assessment</th>
                            <th class="px-4 py-3 font-semibold">Decision</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($churches as $row)
                            @php
                                $church = $row['church'];
                                $report = $row['report'];
                                $pipedriveChurchId = $church->externalReferences->firstWhere('source', 'pipedrive')?->external_id;
                            @endphp
                            <tr class="align-top hover:bg-sky-50/30">
                                <td class="px-4 py-5">
                                    <a href="{{ route('churches.show', $church) }}" hx-get="{{ route('churches.drawer', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $church->id }}" class="font-semibold text-sky-700 hover:text-sky-900">{{ $church->display_name }}</a>
                                    <p class="mt-1 text-xs text-slate-500">{{ collect([$church->address_city, $church->address_state])->filter()->join(', ') ?: 'No location' }}</p>
                                    <p class="mt-2 text-xs text-slate-500">{{ number_format($church->home_people_count) }} home {{ str('person')->plural($church->home_people_count) }}</p>
                                    <div class="mt-2 flex flex-wrap gap-2 text-xs">
                                        @if ($church->email)<span class="rounded-full bg-slate-100 px-2 py-1 text-slate-600">{{ $church->email }}</span>@endif
                                        @if ($church->formatted_phone)<span class="rounded-full bg-slate-100 px-2 py-1 text-slate-600">{{ $church->formatted_phone }}</span>@endif
                                    </div>
                                </td>
                                <td class="px-4 py-5">
                                    @if ($church->pastor)
                                        <p class="font-medium text-amber-700">Unlinked: {{ $church->pastor }}</p>
                                    @else
                                        <p class="text-slate-400">No legacy pastor name</p>
                                    @endif
                                    <p class="mt-2 text-xs text-slate-500">Pipedrive org: {{ $pipedriveChurchId ?: 'Not mapped' }}</p>
                                    @if ($church->website)
                                        <a href="{{ $church->website }}" target="_blank" rel="noreferrer" class="mt-2 block truncate text-xs text-sky-700 hover:text-sky-900">{{ $church->website }}</a>
                                    @endif
                                </td>
                                <td class="px-4 py-5">
                                    @forelse ($row['candidates'] as $candidate)
                                        <div class="mb-3 rounded-xl border border-slate-200 p-3 last:mb-0">
                                            <div class="flex flex-wrap items-start justify-between gap-2">
                                                <a href="{{ route('people.show', $candidate['id']) }}" hx-get="{{ route('people.drawer', $candidate['id']) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $candidate['id'] }}" class="font-semibold text-sky-700 hover:text-sky-900">{{ $candidate['name'] }}</a>
                                                @if (! $row['review'])
                                                    <form method="POST" action="{{ route('admin.data-quality.churches.link', $church) }}">
                                                        @csrf
                                                        <input type="hidden" name="person_id" value="{{ $candidate['id'] }}">
                                                        <button type="submit" class="rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">Link as pastor</button>
                                                    </form>
                                                @endif
                                            </div>
                                            <p class="mt-1 text-xs text-slate-500">{{ collect([$candidate['email'], $candidate['phone']])->filter()->join(' / ') ?: 'No contact details' }}</p>
                                            <div class="mt-2 flex flex-wrap gap-1.5">
                                                @foreach ($candidate['signals'] as $signal)
                                                    <span class="rounded-full bg-sky-100 px-2 py-1 text-[11px] font-semibold text-sky-800">{{ $signal }}</span>
                                                @endforeach
                                                @if ($candidate['affiliation_is_primary'])
                                                    <span class="rounded-full bg-violet-100 px-2 py-1 text-[11px] font-semibold text-violet-800">Primary affiliation</span>
                                                @endif
                                            </div>
                                            <p class="mt-2 text-xs text-slate-500">Pipedrive person: {{ $candidate['pipedrive_id'] ?: 'Not mapped' }}</p>
                                        </div>
                                    @empty
                                        <p class="text-sm font-medium text-slate-500">No Pastor candidate found.</p>
                                        <p class="mt-1 text-xs text-slate-400">Use the church editor to investigate or choose a valid home-church person manually.</p>
                                    @endforelse
                                </td>
                                <td class="px-4 py-5">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $report['confidence'] === 'high' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">{{ str($report['confidence'])->title() }}</span>
                                    <p class="mt-3 text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">{{ str($report['match_reason'] ?: $report['review_reason'] ?: 'needs review')->replace('_', ' ')->title() }}</p>
                                    @if ($report['review_reason'])
                                        <p class="mt-1 max-w-xs text-xs text-amber-700">{{ str($report['review_reason'])->replace('_', ' ')->title() }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-5">
                                    @if ($row['review'])
                                        <span class="rounded-full bg-violet-100 px-2.5 py-1 text-xs font-semibold text-violet-800">{{ str($row['review']->decision)->replace('_', ' ')->title() }}</span>
                                        @if ($row['review']->notes)
                                            <p class="mt-2 max-w-xs text-xs text-slate-600">{{ $row['review']->notes }}</p>
                                        @endif
                                        <p class="mt-2 text-xs text-slate-400">{{ $row['review']->decidedBy?->name ?: 'Unknown user' }} · {{ $row['review']->decided_at?->format('M j, Y') }}</p>
                                        <form method="POST" action="{{ route('admin.data-quality.churches.review.reopen', $church) }}" class="mt-3">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-sky-700 hover:text-sky-900">Reopen review</button>
                                        </form>
                                    @else
                                        <details>
                                            <summary class="cursor-pointer text-xs font-semibold text-sky-700">Record decision</summary>
                                            <form method="POST" action="{{ route('admin.data-quality.churches.review', $church) }}" class="mt-3 space-y-2">
                                                @csrf
                                                <select name="decision" class="crm-select-dense w-full text-xs">
                                                    <option value="no_current_pastor">No current senior pastor</option>
                                                    <option value="deferred">Defer for later review</option>
                                                </select>
                                                <textarea name="notes" rows="3" maxlength="2000" class="crm-input-dense w-full text-xs" placeholder="Reason or evidence for this decision"></textarea>
                                                <button type="submit" class="crm-button-secondary w-full text-xs">Save decision</button>
                                            </form>
                                        </details>
                                    @endif
                                    <div class="mt-4 flex flex-wrap gap-3 text-xs font-semibold">
                                        <a href="{{ route('churches.drawer.edit', $church) }}" hx-get="{{ route('churches.drawer.edit', $church) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $church->id }}" class="text-sky-700 hover:text-sky-900">Edit church</a>
                                        <a href="{{ route('churches.show', $church) }}" class="text-slate-600 hover:text-slate-900">Open page</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-slate-500">No churches match the current review filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $churches->links() }}</div>
        </div>
    </div>
</x-app-layout>
