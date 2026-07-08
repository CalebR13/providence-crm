@props(['message'])

@if ($message)
    <div {{ $attributes->class('pointer-events-none fixed inset-x-3 top-4 z-[70] flex justify-center sm:inset-x-auto sm:right-5 sm:top-5 sm:block') }}>
        <div
            x-data="{ show: true }"
            x-init="setTimeout(() => show = false, 4000)"
            x-show="show"
            x-transition:enter="transition duration-200 ease-out"
            x-transition:enter-start="translate-y-2 opacity-0 sm:translate-x-2 sm:translate-y-0"
            x-transition:enter-end="translate-y-0 opacity-100 sm:translate-x-0"
            x-transition:leave="transition duration-150 ease-in"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="translate-y-2 opacity-0 sm:translate-x-2 sm:translate-y-0"
            role="status"
            aria-live="polite"
            class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border border-emerald-200 bg-white/95 px-4 py-3 text-sm font-semibold text-emerald-950 shadow-2xl shadow-slate-950/15 ring-1 ring-emerald-100 backdrop-blur"
        >
            <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-emerald-500 shadow-sm shadow-emerald-500/50"></span>
            <span class="min-w-0 flex-1">{{ $message }}</span>
            <button type="button" @click="show = false" class="shrink-0 rounded-full p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Dismiss notification">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>
    </div>
@endif
