<x-segment-page :segment-name="$segmentName" :segment-description="$segmentDescription">
    <section class="crm-panel p-6 sm:p-8">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Coming next</p>
            <h3 class="mt-2 text-2xl font-semibold text-slate-950">{{ $segmentName }} segment workspace</h3>
            <p class="mt-3 text-sm leading-6 text-slate-600">This segment is reserved for the optimized table, filters, saved views, and metrics for people with the {{ $segmentName }} profile enabled.</p>
        </div>
    </section>
</x-segment-page>
