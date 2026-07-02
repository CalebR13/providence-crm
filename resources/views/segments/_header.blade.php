<div class="flex items-center justify-between gap-4">
    <div>
        <h2 class="text-xl font-semibold text-white">{{ $segmentName }}</h2>
        <p class="mt-1 text-xs text-slate-300">{{ $segmentDescription }}</p>
    </div>
    <x-new-record-button :href="route('people.create')" />
</div>
