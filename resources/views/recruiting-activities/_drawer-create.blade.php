<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl">
    @php
        $selectedType = old('type', $activity->type);
        $primaryTypeSlugs = ['call', 'text_sms'];
        $primaryTypes = collect($primaryTypeSlugs)
            ->mapWithKeys(fn ($slug) => array_key_exists($slug, $types) ? [$slug => $types[$slug]] : [])
            ->all();
        $groupedTypes = collect($groupedTypes ?? [])
            ->map(fn ($items) => collect($items)->reject(fn ($item) => in_array($item['slug'], $primaryTypeSlugs, true))->values())
            ->filter(fn ($items) => $items->isNotEmpty());
        $selectedTypeLabel = $selectedType
            ? ($types[$selectedType]
                ?? data_get($groupedTypes->flatten(1)->firstWhere('slug', $selectedType), 'name')
                ?? str($selectedType)->replace('_', ' ')->title())
            : '';
        $initialOccurredAt = old('occurred_at', \App\Support\LocalDateTime::local($activity->occurred_at ?? now())?->format('Y-m-d\TH:i'));
    @endphp

    <div class="flex h-full flex-col">
        <div class="border-b border-slate-200 bg-slate-50/80 px-5 py-4">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">New Activity</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">Log recruiting activity</h3>
                    <p class="mt-1 text-xs text-slate-500">Choose a person first. Their linked church is attached automatically.</p>
                </div>
                <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>
        </div>

        <form
            method="POST"
            action="{{ route('activities.store') }}"
            hx-post="{{ route('activities.store') }}"
            hx-target="#record-drawer"
            hx-swap="innerHTML"
            x-data="{ selectedType: @js($selectedType), selectedTypeLabel: @js($selectedTypeLabel), moreOpen: false }"
            class="flex min-h-0 flex-1 flex-col"
        >
            @csrf
            <input type="hidden" name="activity_form_context" value="record_drawer">
            <input type="hidden" name="type" value="{{ $selectedType }}" :value="selectedType">

            <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-5 pt-3">
                <div class="space-y-5">
                    <div>
                        <x-person-search-select
                            name="person_id"
                            label="Person"
                            :selected="old('person_id', $selectedPersonId)"
                            :allow-empty="false"
                            :required="true"
                            :search-on-focus="false"
                            :autofocus="true"
                            :min-chars="2"
                            :error-messages="$errors->get('person_id')"
                            context-church="home"
                            :show-selected-details="true"
                        />
                    </div>

                    <div>
                        <label for="activity-drawer-title" class="flex items-center gap-1 text-sm font-semibold text-slate-700">
                            Activity title
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>
                        <input id="activity-drawer-title" name="title" type="text" value="{{ old('title', $activity->title) }}" class="crm-input" required placeholder="What happened?">
                        <x-input-error :messages="$errors->get('title')" class="mt-2" />
                    </div>

                    <div>
                        <label class="flex items-center gap-1 text-sm font-semibold text-slate-700">
                            Type
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>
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
                                <button type="button" @click="moreOpen = ! moreOpen" :class="selectedType && ! @js(array_keys($primaryTypes)).includes(selectedType) ? 'border-cyan-600 bg-cyan-50 text-cyan-900' : 'border-slate-200 bg-white text-slate-700 hover:border-cyan-200 hover:bg-cyan-50 hover:text-cyan-900'" class="inline-flex h-10 items-center gap-2 rounded-full border px-4 text-sm font-semibold shadow-sm transition">
                                    <span x-text="selectedType && ! @js(array_keys($primaryTypes)).includes(selectedType) ? selectedTypeLabel : 'More'"></span>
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

                    <div x-data="activityDateTime(@js($initialOccurredAt))" @resize.window="positionOpenPopovers()" @scroll.window="positionOpenPopovers()">
                        <input type="hidden" name="occurred_at" value="{{ $initialOccurredAt }}" :value="value">
                        <label class="flex items-center gap-1 text-sm font-semibold text-slate-700">
                            Activity Date/Time
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <div class="relative" @click.outside="dateOpen = false">
                                <button type="button" x-ref="dateButton" @click="toggleDatePopover()" class="inline-flex h-10 items-center gap-2 rounded-full border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-800 shadow-sm transition hover:border-cyan-300 hover:bg-cyan-50 hover:text-cyan-900" :class="dateOpen ? 'border-cyan-400 bg-cyan-50 text-cyan-900 ring-2 ring-cyan-100' : ''" aria-haspopup="dialog" :aria-expanded="dateOpen.toString()">
                                    <x-lucide-calendar-days class="h-4 w-4 text-cyan-700" />
                                    <span class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">Date</span>
                                    <span x-text="dateLabel()"></span>
                                    <x-lucide-chevron-down class="h-4 w-4 text-slate-400" />
                                </button>

                                <div x-show="dateOpen" x-ref="datePopover" x-transition :style="datePopoverStyle" class="fixed z-[80] overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl shadow-slate-950/15" style="display: none;">
                                    <div class="flex items-center justify-between gap-2">
                                        <button type="button" @click="previousMonth()" class="inline-flex h-6 w-6 items-center justify-center rounded-full text-slate-500 transition hover:bg-slate-100 hover:text-slate-950" aria-label="Previous month">
                                            <x-lucide-chevron-left class="h-4 w-4" />
                                        </button>
                                        <p class="text-sm font-semibold text-slate-900" x-text="calendarTitle()"></p>
                                        <button type="button" @click="nextMonth()" class="inline-flex h-6 w-6 items-center justify-center rounded-full text-slate-500 transition hover:bg-slate-100 hover:text-slate-950" aria-label="Next month">
                                            <x-lucide-chevron-right class="h-4 w-4" />
                                        </button>
                                    </div>

                                    <div class="mt-1.5 grid grid-cols-7 gap-0 text-center text-[9px] font-bold uppercase tracking-[0.12em] text-slate-400">
                                        <template x-for="weekday in weekdays" :key="weekday">
                                            <div x-text="weekday"></div>
                                        </template>
                                    </div>

                                    <div class="mt-0.5 grid grid-cols-7 gap-0">
                                        <template x-for="calendarDay in calendarDays()" :key="calendarDay.key">
                                            <button type="button" @click="selectCalendarDate(calendarDay)" class="h-7 rounded-full border text-xs font-semibold transition" :class="{
                                                'border-cyan-700 bg-cyan-700 text-white shadow-sm shadow-cyan-950/20': isSelectedDate(calendarDay),
                                                'border-cyan-200 bg-cyan-50 text-cyan-800': isToday(calendarDay) && !isSelectedDate(calendarDay),
                                                'border-transparent text-slate-400 hover:bg-slate-50 hover:text-slate-600': !calendarDay.currentMonth && !isSelectedDate(calendarDay) && !isToday(calendarDay),
                                                'border-transparent text-slate-700 hover:bg-slate-100': calendarDay.currentMonth && !isSelectedDate(calendarDay) && !isToday(calendarDay)
                                            }">
                                                <span x-text="calendarDay.day"></span>
                                            </button>
                                        </template>
                                    </div>

                                    <div class="mt-1.5 flex justify-end border-t border-slate-100 pt-1.5">
                                        <button type="button" @click="selectToday()" class="rounded-full border border-cyan-200 bg-white px-2.5 py-1 text-xs font-semibold text-cyan-800 transition hover:bg-cyan-50">Today</button>
                                    </div>
                                </div>
                            </div>

                            <div class="relative" @click.outside="timeOpen = false">
                                <button type="button" x-ref="timeButton" @click="toggleTimePopover()" class="inline-flex h-10 items-center gap-2 rounded-full border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-800 shadow-sm transition hover:border-cyan-300 hover:bg-cyan-50 hover:text-cyan-900" :class="timeOpen ? 'border-cyan-400 bg-cyan-50 text-cyan-900 ring-2 ring-cyan-100' : ''" aria-haspopup="listbox" :aria-expanded="timeOpen.toString()">
                                    <x-lucide-clock class="h-4 w-4 text-cyan-700" />
                                    <span class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">Time</span>
                                    <span x-text="timeLabel()"></span>
                                    <x-lucide-chevron-down class="h-4 w-4 text-slate-400" />
                                </button>

                                <div x-show="timeOpen" x-ref="timePopover" x-transition :style="timePopoverStyle" class="fixed z-[80] overflow-hidden rounded-2xl border border-slate-200 bg-white p-2 shadow-xl shadow-slate-950/15" style="display: none;">
                                    <button type="button" @click="setNow(); timeOpen = false" class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-sm font-semibold text-cyan-800 transition hover:bg-cyan-50">
                                        <span>Now</span>
                                        <span class="text-xs font-medium text-cyan-600">Exact current time</span>
                                    </button>
                                    <div class="my-2 h-px bg-slate-100"></div>
                                    <div class="max-h-64 overflow-y-auto pr-1" role="listbox" aria-label="Choose time">
                                        <template x-for="option in timeOptions" :key="option.value">
                                            <button type="button" @click="selectTime(option.value)" class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-sm font-semibold transition" :class="isSelectedTimeOption(option.value) ? 'bg-cyan-700 text-white' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-950'" role="option" :aria-selected="isSelectedTimeOption(option.value).toString()">
                                                <span x-text="option.label"></span>
                                                <span x-show="isSelectedTimeOption(option.value)" class="text-xs font-semibold text-cyan-100">Selected</span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <x-input-error :messages="$errors->get('occurred_at')" class="mt-2" />
                    </div>

                    <div>
                        <label for="activity-drawer-body" class="text-sm font-semibold text-slate-700">Notes</label>
                        <x-markdown-editor id="activity-drawer-body" name="body" :value="old('body', $activity->body)" :rows="4" placeholder="Write activity notes..." />
                        <x-input-error :messages="$errors->get('body')" class="mt-2" />
                    </div>
                </div>
            </div>

            <div class="sticky bottom-0 flex items-center justify-end gap-2 border-t border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
                <button type="button" onclick="window.crmDrawers?.closeRecordDrawer()" class="crm-button-secondary">Cancel</button>
                <button type="submit" class="crm-button-primary gap-2">
                    <x-lucide-plus class="h-4 w-4" /> Create activity
                </button>
            </div>
        </form>
    </div>
</aside>
