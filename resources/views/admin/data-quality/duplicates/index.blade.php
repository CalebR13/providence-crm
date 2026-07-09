<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Data Quality</h2>
            <p class="mt-2 text-sm text-slate-300">Find, compare, dismiss, and merge duplicate people records.</p>
        </div>
    </x-slot>

    <div class="crm-shell space-y-3">
        @include('admin.data-quality._tabs', ['tabs' => $tabs])

        <x-flash-message />

        <div class="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2">
            @include('segments._metric-card', ['label' => 'Open groups', 'value' => number_format($summary['groups'])])
            @include('segments._metric-card', ['label' => 'Affected people', 'value' => number_format($summary['people'])])
            @include('segments._metric-card', ['label' => 'High confidence', 'value' => number_format($summary['high_confidence'])])
            @include('segments._metric-card', ['label' => 'Dismissed', 'value' => number_format($summary['dismissed'])])
        </div>

        <div class="space-y-3">
            @forelse ($groups as $group)
                @php
                    $confidenceClass = match ($group['confidence']) {
                        'High' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                        'Medium' => 'bg-amber-50 text-amber-700 ring-amber-200',
                        default => 'bg-slate-100 text-slate-600 ring-slate-200',
                    };
                @endphp

                <article class="crm-panel overflow-hidden">
                    <div class="flex flex-col gap-4 border-b border-slate-200 bg-white px-4 py-4 lg:flex-row lg:items-start lg:justify-between">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-lg font-semibold text-slate-950">{{ $group['primary_name'] }}</h3>
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold ring-1 {{ $confidenceClass }}">{{ $group['confidence'] }} confidence</span>
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">{{ count($group['person_ids']) }} records</span>
                                <span class="rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700">Score {{ $group['score'] }}</span>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($group['signals'] as $signal)
                                    <span class="crm-chip bg-slate-50">{{ str($signal['label'])->title() }}</span>
                                @endforeach
                            </div>
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-2">
                            <a href="{{ route('admin.data-quality.duplicates.compare', $group['key']) }}" class="crm-button-primary gap-2">
                                <x-lucide-columns-2 class="h-4 w-4" />
                                Compare
                            </a>
                            <form method="POST" action="{{ route('admin.data-quality.duplicates.dismiss', $group['key']) }}" onsubmit="return confirm('Mark this group as not a duplicate?');">
                                @csrf
                                <button type="submit" class="crm-button-secondary gap-2">
                                    <x-lucide-check class="h-4 w-4" />
                                    Not duplicate
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="grid gap-0 divide-y divide-slate-100 lg:grid-cols-2 lg:divide-x lg:divide-y-0 xl:grid-cols-3">
                        @foreach ($group['people'] as $person)
                            <div class="p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <a href="{{ route('people.show', $person) }}" class="font-semibold text-slate-950 hover:text-sky-700">{{ $person->full_name }}</a>
                                        <p class="mt-1 text-xs font-medium uppercase tracking-[0.12em] text-slate-400">ID {{ $person->id }} · Updated {{ optional($person->updated_at)->format('M j, Y') }}</p>
                                    </div>
                                    <a href="{{ route('admin.data-quality.duplicates.compare', ['groupKey' => $group['key'], 'survivor_id' => $group['people']->first()->id, 'duplicate_id' => $person->id]) }}" class="text-xs font-semibold text-sky-700">Use in merge</a>
                                </div>

                                <dl class="mt-4 grid gap-2 text-sm">
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-slate-500">Email</dt>
                                        <dd class="text-right font-medium text-slate-800">{{ $person->email ?: 'Blank' }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-slate-500">Phone</dt>
                                        <dd class="text-right font-medium text-slate-800">{{ $person->formatted_phone ?: 'Blank' }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-slate-500">Church</dt>
                                        <dd class="text-right font-medium text-slate-800">{{ $person->homeChurch?->shortened_name ?: 'Blank' }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-slate-500">Profiles</dt>
                                        <dd class="text-right font-medium text-slate-800">{{ collect($person->profileSummaries())->pluck('label')->join(', ') ?: 'None' }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-slate-500">Related data</dt>
                                        <dd class="text-right font-medium text-slate-800">{{ number_format($person->notes_count + $person->activity_targets_count + $person->church_affiliations_count + $person->household_memberships_count + $person->external_references_count) }} linked</dd>
                                    </div>
                                </dl>
                            </div>
                        @endforeach
                    </div>
                </article>
            @empty
                <div class="crm-panel p-8 text-center">
                    <x-lucide-circle-check-big class="mx-auto h-10 w-10 text-emerald-500" />
                    <h3 class="mt-3 text-lg font-semibold text-slate-950">No open duplicate groups</h3>
                    <p class="mt-1 text-sm text-slate-500">The current finder did not detect any unresolved duplicate people.</p>
                </div>
            @endforelse
        </div>

        <div>{{ $groups->links() }}</div>
    </div>
</x-app-layout>
