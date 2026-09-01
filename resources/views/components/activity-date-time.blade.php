@props([
    'name',
    'label',
    'value' => null,
    'required' => false,
])

<div x-data="activityDateTime(@js($value))" @resize.window="positionOpenPopovers()" @scroll.window="positionOpenPopovers()" data-activity-date-time="{{ $name }}">
    <input type="hidden" name="{{ $name }}" value="{{ $value }}" :value="value">
    <label class="flex items-center gap-1 text-sm font-semibold text-slate-700">
        {{ $label }}
        @if ($required)
            <span class="text-rose-500" aria-hidden="true">*</span>
        @else
            <span class="font-normal text-slate-400">(optional)</span>
        @endif
    </label>

    <div class="mt-2 flex flex-wrap items-center gap-2">
        <div class="relative">
            <button type="button" x-ref="dateButton" @click.stop="toggleDatePopover()" class="inline-flex h-10 items-center gap-2 rounded-full border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-800 shadow-sm transition hover:border-cyan-300 hover:bg-cyan-50 hover:text-cyan-900" :class="dateOpen ? 'border-cyan-400 bg-cyan-50 text-cyan-900 ring-2 ring-cyan-100' : ''" aria-haspopup="dialog" :aria-expanded="dateOpen.toString()">
                <x-lucide-calendar-days class="h-4 w-4 text-cyan-700" />
                <span class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">Date</span>
                <span x-text="dateLabel()"></span>
                <x-lucide-chevron-down class="h-4 w-4 text-slate-400" />
            </button>

            <template x-teleport="body">
            <div x-show="dateOpen" x-ref="datePopover" x-transition :style="datePopoverStyle" class="fixed z-[80] overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl shadow-slate-950/15" style="display: none;" @click.outside="dateOpen = false">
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
            </template>
        </div>

        <div class="relative">
            <button type="button" x-ref="timeButton" @click.stop="toggleTimePopover()" class="inline-flex h-10 items-center gap-2 rounded-full border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-800 shadow-sm transition hover:border-cyan-300 hover:bg-cyan-50 hover:text-cyan-900" :class="timeOpen ? 'border-cyan-400 bg-cyan-50 text-cyan-900 ring-2 ring-cyan-100' : ''" aria-haspopup="listbox" :aria-expanded="timeOpen.toString()">
                <x-lucide-clock class="h-4 w-4 text-cyan-700" />
                <span class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">Time</span>
                <span x-text="timeLabel()"></span>
                <x-lucide-chevron-down class="h-4 w-4 text-slate-400" />
            </button>

            <template x-teleport="body">
            <div x-show="timeOpen" x-ref="timePopover" x-transition :style="timePopoverStyle" class="fixed z-[80] overflow-hidden rounded-2xl border border-slate-200 bg-white p-2 shadow-xl shadow-slate-950/15" style="display: none;" @click.outside="timeOpen = false">
                <button type="button" @click="setNow()" class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-sm font-semibold text-cyan-800 transition hover:bg-cyan-50">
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
            </template>
        </div>

        @unless ($required)
            <button type="button" x-show="hasValue" @click="clear()" class="h-10 px-2 text-sm font-semibold text-slate-500 transition hover:text-slate-900" style="display: none;">Clear</button>
        @endunless
    </div>

    <x-input-error :messages="$errors->get($name)" class="mt-2" />
</div>
