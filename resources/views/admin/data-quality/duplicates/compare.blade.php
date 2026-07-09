<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">Duplicate Comparison</h2>
                <p class="mt-2 text-sm text-slate-300">Choose the survivor, review field-level differences, then merge related history safely.</p>
            </div>
            <a href="{{ route('admin.data-quality.duplicates.index') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Back to duplicates</a>
        </div>
    </x-slot>

    <div class="crm-shell space-y-3">
        @include('admin.data-quality._tabs', ['tabs' => $tabs])

        <x-flash-message />

        @if ($errors->any())
            <div class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        <section class="crm-panel p-4">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-lg font-semibold text-slate-950">{{ $group['primary_name'] }}</h3>
                        <span class="rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700">{{ $group['confidence'] }} confidence</span>
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">{{ count($group['person_ids']) }} records in group</span>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($group['signals'] as $signal)
                            <span class="crm-chip bg-slate-50">{{ str($signal['label'])->title() }}</span>
                        @endforeach
                    </div>
                </div>

                <form method="GET" action="{{ route('admin.data-quality.duplicates.compare', $group['key']) }}" class="grid gap-2 sm:grid-cols-[12rem_12rem_auto] sm:items-end">
                    <label class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">
                        Survivor
                        <select name="survivor_id" class="crm-select mt-1 rounded-lg px-3 py-2">
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected($person->id === $survivor->id)>#{{ $person->id }} {{ $person->full_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">
                        Duplicate
                        <select name="duplicate_id" class="crm-select mt-1 rounded-lg px-3 py-2">
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected($person->id === $duplicate->id)>#{{ $person->id }} {{ $person->full_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="crm-button-secondary justify-center">Compare pair</button>
                </form>
            </div>
        </section>

        <div class="grid gap-3 lg:grid-cols-2">
            @foreach ([['label' => 'Survivor', 'person' => $survivor, 'tone' => 'emerald'], ['label' => 'Duplicate to merge', 'person' => $duplicate, 'tone' => 'amber']] as $card)
                @php $person = $card['person']; $summary = $relationSummaries[$person->id] ?? []; @endphp
                <section class="crm-panel p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">{{ $card['label'] }}</p>
                            <h3 class="mt-1 text-xl font-semibold text-slate-950">{{ $person->full_name }}</h3>
                            <p class="mt-1 text-sm text-slate-500">ID {{ $person->id }} · Updated {{ optional($person->updated_at)->format('M j, Y g:i A') }}</p>
                        </div>
                        <a href="{{ route('people.show', $person) }}" class="text-sm font-semibold text-sky-700">Open record</a>
                    </div>

                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        <div>
                            <p class="crm-muted">Email</p>
                            <p class="mt-1 font-medium text-slate-950">{{ $person->email ?: 'Blank' }}</p>
                        </div>
                        <div>
                            <p class="crm-muted">Phone</p>
                            <p class="mt-1 font-medium text-slate-950">{{ $person->formatted_phone ?: 'Blank' }}</p>
                        </div>
                        <div>
                            <p class="crm-muted">Church</p>
                            <p class="mt-1 font-medium text-slate-950">{{ $person->homeChurch?->display_name ?: 'Blank' }}</p>
                        </div>
                        <div>
                            <p class="crm-muted">Profiles</p>
                            <p class="mt-1 font-medium text-slate-950">{{ collect($person->profileSummaries())->map(fn ($profile) => $profile['label'].($profile['detail'] ? ': '.$profile['detail'] : ''))->join(', ') ?: 'None' }}</p>
                        </div>
                    </div>

                    <div class="mt-5 grid grid-cols-3 gap-2 text-center sm:grid-cols-5">
                        @foreach ($summary as $label => $count)
                            <div class="rounded-xl bg-slate-50 px-2 py-2">
                                <p class="text-base font-semibold text-slate-950">{{ number_format($count) }}</p>
                                <p class="mt-0.5 text-[0.65rem] font-semibold uppercase tracking-[0.08em] text-slate-500">{{ str($label)->replace('_', ' ')->title() }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <form method="POST" action="{{ route('admin.data-quality.duplicates.merge', $group['key']) }}" class="crm-panel overflow-hidden">
            @csrf
            <input type="hidden" name="survivor_id" value="{{ $survivor->id }}">
            <input type="hidden" name="duplicate_id" value="{{ $duplicate->id }}">

            <div class="border-b border-slate-200 bg-slate-50 px-5 py-4">
                <h3 class="text-lg font-semibold text-slate-950">Field-Level Merge Choices</h3>
                <p class="mt-1 text-sm text-slate-500">Related history is always moved to the survivor. For field conflicts, keep the survivor value unless you explicitly choose the duplicate value.</p>
            </div>

            @foreach ($fieldComparisons as $section => $fields)
                <section class="border-b border-slate-200 last:border-b-0">
                    <div class="bg-white px-5 py-3">
                        <h4 class="text-sm font-semibold uppercase tracking-[0.16em] text-sky-700">{{ $section }}</h4>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-xs uppercase tracking-[0.08em] text-slate-500">
                                <tr>
                                    <th class="px-5 py-2 font-semibold">Field</th>
                                    <th class="px-5 py-2 font-semibold">Keep survivor</th>
                                    <th class="px-5 py-2 font-semibold">Use duplicate</th>
                                    <th class="px-5 py-2 font-semibold">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @foreach ($fields as $field)
                                    <tr @class(['bg-emerald-50/40' => $field['same']])>
                                        <td class="px-5 py-3 font-medium text-slate-950">{{ $field['label'] }}</td>
                                        <td class="px-5 py-3 text-slate-700">
                                            <label class="flex items-start gap-2">
                                                <input type="radio" name="field_sources[{{ $field['key'] }}]" value="survivor" @checked($field['recommended_source'] === 'survivor') class="mt-1 border-slate-300 text-sky-600 focus:ring-sky-500">
                                                <span>{{ $field['survivor_value'] }}</span>
                                            </label>
                                        </td>
                                        <td class="px-5 py-3 text-slate-700">
                                            <label class="flex items-start gap-2">
                                                <input type="radio" name="field_sources[{{ $field['key'] }}]" value="duplicate" @checked($field['recommended_source'] === 'duplicate') class="mt-1 border-slate-300 text-sky-600 focus:ring-sky-500">
                                                <span>{{ $field['duplicate_value'] }}</span>
                                            </label>
                                        </td>
                                        <td class="px-5 py-3">
                                            @if ($field['same'])
                                                <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">Same</span>
                                            @elseif ($field['recommended_source'] === 'duplicate')
                                                <span class="rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700">Auto-fill missing survivor field</span>
                                            @else
                                                <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700">Conflict</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach

            <div class="flex flex-col gap-4 bg-slate-50 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="confirm_merge" value="1" class="mt-1 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                    <span>I understand this will move related data to {{ $survivor->full_name }} and delete duplicate record #{{ $duplicate->id }}.</span>
                </label>
                <div class="flex shrink-0 flex-wrap gap-2">
                    <button type="submit" class="crm-button-primary gap-2" onclick="return confirm('Merge {{ $duplicate->full_name }} into {{ $survivor->full_name }}? This cannot be undone from the UI.');">
                        <x-lucide-git-merge class="h-4 w-4" />
                        Merge duplicate
                    </button>
                </div>
            </div>
        </form>

        <section class="crm-panel p-5">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h3 class="font-semibold text-slate-950">Not a duplicate?</h3>
                    <p class="mt-1 text-sm text-slate-500">Dismiss this exact group so it no longer appears in the duplicate queue.</p>
                </div>
                <form method="POST" action="{{ route('admin.data-quality.duplicates.dismiss', $group['key']) }}" onsubmit="return confirm('Mark this group as not a duplicate?');">
                    @csrf
                    <button type="submit" class="crm-button-secondary gap-2">
                        <x-lucide-check class="h-4 w-4" />
                        Mark not duplicate
                    </button>
                </form>
            </div>
        </section>
    </div>
</x-app-layout>
