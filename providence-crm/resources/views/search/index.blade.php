<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-sm uppercase tracking-[0.3em] text-sky-200/80">Search</p>
            <h2 class="mt-2 text-3xl font-semibold text-white">All search results</h2>
            <p class="mt-2 text-sm text-slate-300">{{ $query !== '' ? 'Showing mixed people and church matches for “'.$query.'”.' : 'Enter a term in the global search bar to find people and churches.' }}</p>
        </div>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel overflow-hidden p-0">
            @if ($query === '')
                <div class="p-8 text-slate-500">Enter a search term to begin.</div>
            @elseif ($results->isEmpty())
                <div class="p-8 text-slate-500">No results found for <span class="font-semibold text-slate-700">{{ $query }}</span>.</div>
            @else
                <div class="divide-y divide-slate-200">
                    @foreach ($results as $result)
                        <a href="{{ $result['url'] }}" class="flex items-start gap-4 px-6 py-5 transition hover:bg-slate-50">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-sky-100 text-xs font-bold text-sky-800">{{ $result['icon'] }}</div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-3">
                                    <p class="truncate text-lg font-semibold text-slate-950">{!! $result['title_html'] !!}</p>
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{ $result['badge'] }}</span>
                                </div>
                                <p class="mt-1 text-sm text-slate-600">{!! $result['subtitle_html'] !!}</p>
                                <p class="mt-1 text-xs font-medium uppercase tracking-[0.18em] text-sky-700">{{ $result['match_context'] }}</p>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
