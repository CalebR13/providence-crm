<div id="person-drawer-modal">
    @php
        $isEditing = $isEditing ?? false;
        $formAction = $isEditing ? route('activities.update', $activity) : route('activities.store');
        $selectedType = old('type', $activity->type ?: 'call');
        $primaryTypeSlugs = ['call', 'text_sms'];
        $primaryTypes = collect($primaryTypeSlugs)
            ->mapWithKeys(fn ($slug) => array_key_exists($slug, $types) ? [$slug => $types[$slug]] : [])
            ->all();
        $groupedTypes = collect($groupedTypes ?? [])
            ->map(fn ($items) => collect($items)->reject(fn ($item) => in_array($item['slug'], $primaryTypeSlugs, true))->values())
            ->filter(fn ($items) => $items->isNotEmpty());
        $selectedTypeLabel = $types[$selectedType]
            ?? $groupedTypes->flatten(1)->firstWhere('slug', $selectedType)['name']
            ?? str($selectedType)->replace('_', ' ')->title();
        $initialOccurredAt = old('occurred_at', \App\Support\LocalDateTime::inputValue($activity->occurred_at ?? now()));
    @endphp

    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/45 p-3 sm:p-4" onclick="if (event.target === this) document.getElementById('person-drawer-modal')?.replaceChildren()">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 bg-slate-50/80 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">{{ $isEditing ? 'Edit Activity' : 'Add Activity' }}</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $person->full_name }}</h3>
                    @if ($person->homeChurch)
                        <p class="mt-1 text-xs text-slate-500">Will also attach to {{ $person->homeChurch->display_name }}.</p>
                    @endif
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" aria-label="Close activity form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form
                method="POST"
                action="{{ $formAction }}"
                @if ($isEditing) hx-patch="{{ $formAction }}" @else hx-post="{{ $formAction }}" @endif
                hx-target="#person-drawer-modal"
                hx-swap="outerHTML"
                x-data="{ selectedType: @js($selectedType), selectedTypeLabel: @js($selectedTypeLabel), moreOpen: false }"
                class="max-h-[calc(92vh-5rem)] overflow-y-auto"
            >
                <div class="space-y-5 p-5">
                    @csrf
                    @if ($isEditing)
                        @method('PATCH')
                    @endif
                    <input type="hidden" name="person_id" value="{{ $person->id }}">
                    <input type="hidden" name="type" value="{{ $selectedType }}" :value="selectedType">

                    <div>
                        <label for="quick-activity-title" class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                            Activity title
                            <span class="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-rose-700 ring-1 ring-rose-100">Required</span>
                        </label>
                        <input id="quick-activity-title" name="title" type="text" value="{{ old('title', $activity->title) }}" class="crm-input" required autofocus placeholder="What happened?">
                        <x-input-error :messages="$errors->get('title')" class="mt-2" />
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                                Type
                                <span class="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-rose-700 ring-1 ring-rose-100">Required</span>
                            </label>
                            <p class="text-xs text-slate-500">Most manual activities are one tap.</p>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            @foreach ($primaryTypes as $value => $label)
                                <button type="button" @click="selectedType = @js($value); selectedTypeLabel = @js($label); moreOpen = false" :class="selectedType === @js($value) ? 'border-cyan-600 bg-cyan-700 text-white shadow-cyan-950/15' : 'border-slate-200 bg-white text-slate-700 hover:border-cyan-200 hover:bg-cyan-50 hover:text-cyan-900'" class="inline-flex h-10 items-center gap-2 rounded-full border px-4 text-sm font-semibold shadow-sm transition">
                                    @if ($value === 'call')
                                        <x-lucide-phone class="h-4 w-4" />
                                    @else
                                        <x-lucide-message-square class="h-4 w-4" />
                                    @endif
                                    {{ $label }}
                                </button>
                            @endforeach

                            <div class="relative" @click.outside="moreOpen = false">
                                <button type="button" @click="moreOpen = ! moreOpen" :class="! @js(array_keys($primaryTypes)).includes(selectedType) ? 'border-cyan-600 bg-cyan-50 text-cyan-900' : 'border-slate-200 bg-white text-slate-700 hover:border-cyan-200 hover:bg-cyan-50 hover:text-cyan-900'" class="inline-flex h-10 items-center gap-2 rounded-full border px-4 text-sm font-semibold shadow-sm transition">
                                    <x-lucide-list-plus class="h-4 w-4" />
                                    <span x-text="! @js(array_keys($primaryTypes)).includes(selectedType) ? selectedTypeLabel : 'More'"></span>
                                    <x-lucide-chevron-down class="h-4 w-4" />
                                </button>

                                <div x-show="moreOpen" x-transition class="absolute left-0 z-40 mt-2 w-80 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-950/15" style="display: none;">
                                    <div class="max-h-80 overflow-y-auto p-2">
                                        @foreach ($groupedTypes as $category => $items)
                                            <div class="px-2 pb-1 pt-2 text-[11px] font-bold uppercase tracking-[0.16em] text-slate-400">{{ str($category)->headline() }}</div>
                                            @foreach ($items as $item)
                                                <button type="button" @click="selectedType = @js($item['slug']); selectedTypeLabel = @js($item['name']); moreOpen = false" class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-sm text-slate-700 transition hover:bg-sky-50 hover:text-sky-900">
                                                    <span>{{ $item['name'] }}</span>
                                                    <span x-show="selectedType === @js($item['slug'])" class="text-xs font-semibold text-cyan-700">Selected</span>
                                                </button>
                                            @endforeach
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                        <x-input-error :messages="$errors->get('type')" class="mt-2" />
                    </div>

                    <div x-data="activityDateTime(@js($initialOccurredAt))" class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4">
                        <input type="hidden" name="occurred_at" value="{{ $initialOccurredAt }}" :value="value">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                                Date and time
                                <span class="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-rose-700 ring-1 ring-rose-100">Required</span>
                            </label>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" @click="setNow()" class="rounded-full border border-cyan-200 bg-white px-3 py-1.5 text-xs font-semibold text-cyan-800 transition hover:bg-cyan-50">Now</button>
                                <button type="button" @click="setRelativeDate(0)" class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-white hover:text-slate-950">Today</button>
                                <button type="button" @click="setRelativeDate(-1)" class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-white hover:text-slate-950">Yesterday</button>
                            </div>
                        </div>

                        <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_auto]">
                            <div class="grid grid-cols-[1fr_5rem_5.75rem] gap-2">
                                <select x-model="month" @change="clampDay()" class="rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm focus:border-sky-500 focus:ring-sky-500" aria-label="Month">
                                    <template x-for="option in months" :key="option.value">
                                        <option :value="option.value" x-text="option.label"></option>
                                    </template>
                                </select>
                                <select x-model="day" class="rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm focus:border-sky-500 focus:ring-sky-500" aria-label="Day">
                                    <template x-for="option in daysInMonth()" :key="option">
                                        <option :value="option" x-text="option"></option>
                                    </template>
                                </select>
                                <input x-model="year" @input="clampDay()" type="number" min="1900" max="2100" class="rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm focus:border-sky-500 focus:ring-sky-500" aria-label="Year">
                            </div>

                            <div class="grid grid-cols-[4.5rem_4.5rem_5rem] gap-2">
                                <select x-model="hour" class="rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm focus:border-sky-500 focus:ring-sky-500" aria-label="Hour">
                                    <template x-for="option in 12" :key="option">
                                        <option :value="option" x-text="option"></option>
                                    </template>
                                </select>
                                <select x-model="minute" class="rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm focus:border-sky-500 focus:ring-sky-500" aria-label="Minute">
                                    <template x-for="option in minuteOptions" :key="option">
                                        <option :value="option" x-text="option"></option>
                                    </template>
                                </select>
                                <select x-model="meridiem" class="rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-900 shadow-sm focus:border-sky-500 focus:ring-sky-500" aria-label="AM or PM">
                                    <option>AM</option>
                                    <option>PM</option>
                                </select>
                            </div>
                        </div>

                        <p class="mt-3 text-xs font-medium text-slate-500">Saving as <span class="text-slate-800" x-text="summary()"></span></p>
                        <x-input-error :messages="$errors->get('occurred_at')" class="mt-2" />
                    </div>

                    <div>
                        <label for="quick-activity-body" class="text-sm font-semibold text-slate-700">Notes</label>
                        <x-markdown-editor id="quick-activity-body" name="body" :value="old('body', $activity->body)" :rows="4" placeholder="Write activity notes..." />
                        <x-input-error :messages="$errors->get('body')" class="mt-2" />
                    </div>
                </div>

                <div class="sticky bottom-0 flex items-center justify-end gap-2 border-t border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
                    <button type="button" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" class="crm-button-secondary">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2">
                        @if ($isEditing)
                            <x-lucide-save class="h-4 w-4" /> Save activity
                        @else
                            <x-lucide-plus class="h-4 w-4" /> Add activity
                        @endif
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
