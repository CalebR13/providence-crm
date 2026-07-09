@php
    $fieldId = ($fieldIdPrefix ?? 'segment_church_filter').'_'.substr(md5(uniqid('', true)), 0, 8);
    $selectedChurchIds = collect($selectedChurchIds ?? [])->map(fn ($id) => (string) $id)->values();
    $churchStatus = $churchStatus ?? '';
    $clearEvent = $clearEvent ?? 'clear-segment-churches';
    $countAttribute = $countAttribute ?? 'active_person_count';
    $countLabel = $countLabel ?? 'person';
    $emptyMessage = $emptyMessage ?? 'No churches match this segment.';
@endphp

<div
    x-data="{
        query: '',
        selectedChurches: @js($selectedChurchIds),
        churchStatus: @js($churchStatus),
        normalizedQuery() { return this.query.trim().toLowerCase(); },
        optionVisible(option) {
            const query = this.normalizedQuery();

            return query === '' || option.dataset.searchLabel.includes(query);
        },
        visibleCount() {
            return Array.from(this.$root.querySelectorAll('[data-church-option]')).filter((option) => this.optionVisible(option)).length;
        },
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
        type="search"
        x-model="query"
        class="crm-input-dense mt-3"
        placeholder="Search churches..."
        autocomplete="off"
    >

    <div role="group" aria-label="Church" class="mt-2 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-inner shadow-slate-950/5">
        @forelse ($churches as $church)
            @php
                $value = (string) $church->id;
                $activePersonCount = (int) $church->{$countAttribute};
                $searchLabel = str($church->display_name)->lower()->toString();
            @endphp
            <label
                data-church-option
                data-search-label="{{ $searchLabel }}"
                x-show="optionVisible($el)"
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

        @if ($churches->isNotEmpty())
            <p x-show="visibleCount() === 0" class="px-3 py-2.5 text-sm text-slate-500" style="display: none;">No churches match this search.</p>
        @endif
    </div>
</div>
