<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Data Quality</h2>
            <p class="mt-2 text-sm text-slate-300">Review missing fields, likely duplicates, and relationship gaps across people and churches.</p>
        </div>
    </x-slot>

    <div class="crm-shell space-y-3">
        @include('admin.data-quality._tabs', ['tabs' => $tabs])

        <a href="{{ route('admin.data-quality.profile-corrections.index') }}" class="crm-panel flex items-center justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-xl">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-sky-600">Old Paths</p>
                <h3 class="mt-1 text-lg font-semibold text-slate-950">Profile correction proposals</h3>
            </div>
            <span class="text-sm font-semibold text-sky-700">Open queue</span>
        </a>

        <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($categories as $category)
                <a href="{{ $category['href'] }}" class="crm-panel p-6 transition hover:-translate-y-0.5 hover:shadow-2xl">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Issue</p>
                    <h3 class="mt-3 text-lg font-semibold text-slate-950">{{ $category['label'] }}</h3>
                    @if (! empty($category['description']))
                        <p class="mt-2 text-sm text-slate-500">{{ $category['description'] }}</p>
                    @endif
                    <div class="mt-6 flex items-end justify-between">
                        <p class="text-4xl font-semibold text-slate-950">{{ $category['count'] }}</p>
                        <span class="text-sm font-semibold text-sky-700">View records</span>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
</x-app-layout>
