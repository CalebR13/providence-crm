@php
    $fieldId = ($fieldIdPrefix ?? 'segment_church_filter').'_'.substr(md5(uniqid('', true)), 0, 8);
    $selectedChurchIds = collect($selectedChurchIds ?? [])->map(fn ($id) => (string) $id)->values();
    $churchStatus = $churchStatus ?? '';
    $clearEvent = $clearEvent ?? 'clear-segment-churches';
    $countAttribute = $countAttribute ?? 'active_person_count';
    $countLabel = $countLabel ?? 'person';
    $emptyMessage = $emptyMessage ?? 'No churches match this segment.';
    $query = $query ?? '';
    $searchUrl = $searchUrl ?? url()->current();
    $containerId = $fieldId.'_options';
@endphp

<div
    id="{{ $containerId }}"
    data-church-filter-options
    x-data="{
        query: @js($query),
        selectedChurches: @js($selectedChurchIds),
        churchStatus: @js($churchStatus),
    }"
    x-effect="if (churchStatus === 'none') selectedChurches = []"
    x-on:{{ $clearEvent }}.window="selectedChurches = []; churchStatus = ''"
>
    <div class="flex items-center justify-between gap-3">
        <x-input-label :for="$fieldId" :value="'Church'" />
        <span class="text-xs font-semibold text-slate-500">{{ number_format($churches->count()) }} churches</span>
    </div>

    <label class="mt-3 block">
        <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Church Status</span>
        <select name="church_status" x-model="churchStatus" class="crm-select-dense mt-1">
            <option value="">Any church status</option>
            <option value="has">Has Church</option>
            <option value="none">No Church</option>
        </select>
    </label>

    <input
        id="{{ $fieldId }}"
        name="q"
        type="search"
        x-model="query"
        hx-get="{{ $searchUrl }}"
        hx-trigger="input changed delay:250ms"
        hx-target="#{{ $containerId }}"
        hx-swap="outerHTML"
        hx-include="closest form"
        class="crm-input-dense mt-3"
        placeholder="Search churches..."
        autocomplete="off"
    >

    <div role="group" aria-label="Church" class="mt-2 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-inner shadow-slate-950/5">
        @forelse ($churches as $church)
            @php
                $value = (string) $church->id;
                $activePersonCount = (int) $church->{$countAttribute};
            @endphp
            <label
                data-church-option
                class="flex cursor-pointer items-center justify-between gap-3 px-3 py-2.5 text-sm font-medium transition hover:bg-sky-50"
                :class="selectedChurches.includes(@js($value)) ? 'bg-sky-50 text-sky-900' : 'text-slate-700'"
            >
                <span class="flex min-w-0 items-center gap-2">
                    <input type="checkbox" name="home_church_ids[]" value="{{ $church->id }}" x-model="selectedChurches" @change="if ($event.target.checked) churchStatus = 'has'" @checked($selectedChurchIds->contains($value)) class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                    <span class="truncate">{{ $church->display_name }}</span>
                </span>
                <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">
                    {{ number_format($activePersonCount) }} {{ str($countLabel)->plural($activePersonCount) }}
                </span>
            </label>
        @empty
            <p class="px-3 py-2.5 text-sm text-slate-500">{{ $emptyMessage }}</p>
        @endforelse
    </div>
</div>
