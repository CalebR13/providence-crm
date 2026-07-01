@php
    $crmShellUserKey = auth()->id() ?? 'guest';
    $crmShellStorageKey = 'crmSidebarCollapsed:'.$crmShellUserKey;
    $crmShellCookieName = 'crm_sidebar_collapsed_'.$crmShellUserKey;
    $crmSidebarInitiallyCollapsed = request()->cookie($crmShellCookieName) === 'collapsed';
@endphp<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-crm-sidebar-collapsed="{{ $crmSidebarInitiallyCollapsed ? 'true' : 'false' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Providence CRM') }}</title>

        <script>
            (() => {
                const storageKey = @js($crmShellStorageKey);
                const root = document.documentElement;
                let preference = null;

                try {
                    preference = window.localStorage.getItem(storageKey);
                } catch {
                    preference = null;
                }

                if (preference !== 'collapsed' && preference !== 'expanded') {
                    preference = root.dataset.crmSidebarCollapsed === 'true' ? 'collapsed' : 'expanded';
                }

                root.dataset.crmSidebarCollapsed = preference === 'collapsed' ? 'true' : 'false';
            })();
        </script>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body x-data class="bg-slate-950 font-sans text-slate-100 antialiased">
        <div
            data-crm-main
            data-sidebar-cookie-name="{{ $crmShellCookieName }}"
            data-sidebar-storage-key="{{ $crmShellStorageKey }}"
            class="min-h-screen bg-[radial-gradient(circle_at_top,_rgba(56,189,248,0.14),_transparent_32%),linear-gradient(180deg,_#020617_0%,_#111827_48%,_#f8fafc_48%,_#f8fafc_100%)] {{ $crmSidebarInitiallyCollapsed ? 'lg:pl-16' : 'lg:pl-56' }}"
            :class="$store.shell.sidebarCollapsed ? 'lg:!pl-16' : 'lg:!pl-56'"
        >
            @include('layouts.navigation')

            <div class="sticky top-0 z-40 hidden border-b border-white/10 bg-slate-950/70 backdrop-blur-xl lg:block">
                <div class="mx-auto flex max-w-[1920px] items-center justify-between gap-4 px-4 py-2 xl:px-5">
                    <div class="w-32"></div>

                    <div class="min-w-0 flex-1">
                        <div
                            x-data="globalSearch('{{ route('search.suggestions') }}', '{{ route('search.index') }}')"
                            @click.outside="close()"
                            class="relative mx-auto max-w-3xl"
                        >
                            <form @submit.prevent="submit()" class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-5 flex items-center text-slate-400">
                                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m21 21-4.35-4.35m1.85-5.15a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z" />
                                    </svg>
                                </span>
                                <input
                                    x-model="query"
                                @focus="if (query.trim().length >= 2) resultsOpen = true"
                                @keydown.arrow-down.prevent="moveNext()"
                                @keydown.arrow-up.prevent="movePrevious()"
                                @keydown.enter.prevent="submit()"
                                @keydown.escape.prevent="close()"
                                    type="search"
                                    placeholder="Search people and churches"
                                    class="h-11 w-full rounded-xl border border-sky-500/60 bg-slate-950/85 pl-12 pr-12 text-sm text-slate-100 shadow-lg shadow-slate-950/20 placeholder:text-slate-400 focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-500/40"
                                >
                                <button
                                    x-show="query"
                                    x-transition.opacity
                                    type="button"
                                    @click="query = ''; results = []; activeIndex = -1; close()"
                                    class="absolute inset-y-0 right-5 flex items-center text-slate-400 hover:text-white"
                                >
                                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </form>

                            <div
                                x-show="resultsOpen"
                                x-transition.opacity
                                class="absolute left-0 right-0 top-full mt-3 overflow-hidden rounded-3xl border border-white/10 bg-slate-900/95 shadow-2xl shadow-slate-950/40 backdrop-blur"
                                style="display: none;"
                            >
                                <div class="border-b border-white/10 px-5 py-4 text-sm font-semibold text-slate-200">
                                    All search results
                                </div>

                                <template x-if="loading">
                                    <div class="px-5 py-4 text-sm text-slate-400">Searching...</div>
                                </template>

                                <template x-if="!loading && results.length === 0">
                                    <div class="px-5 py-4 text-sm text-slate-400">No results found.</div>
                                </template>

                                <div x-show="!loading && results.length > 0" class="max-h-[28rem] overflow-y-auto">
                                    <template x-for="(result, index) in results" :key="`${result.type}-${result.id}`">
                                        <a
                                            :href="result.url"
                                            class="flex items-start gap-4 border-b border-white/5 px-5 py-4 transition last:border-b-0"
                                            :class="activeIndex === index ? 'bg-white/10' : 'hover:bg-white/5'"
                                            @mouseenter="activeIndex = index"
                                        >
                                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-sky-500/15 text-xs font-bold text-sky-200" x-text="result.icon"></div>
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center gap-3">
                                                    <p class="truncate text-base font-semibold text-white" x-html="result.title_html"></p>
                                                    <span class="rounded-full bg-white/10 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-300" x-text="result.badge"></span>
                                                </div>
                                                <p class="mt-1 truncate text-sm text-slate-400" x-html="result.subtitle_html"></p>
                                                <p class="mt-1 text-[11px] font-medium uppercase tracking-[0.16em] text-sky-300" x-text="result.match_context"></p>
                                            </div>
                                        </a>
                                    </template>
                                </div>

                                <div class="border-t border-white/10 px-5 py-3 text-right">
                                    <button @click="submit()" type="button" class="text-sm font-semibold text-sky-300 hover:text-white">See all results</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex w-32 justify-end">
                        <x-dropdown align="right" width="48">
                            <x-slot name="trigger">
                                    <button class="inline-flex items-center rounded-lg border border-white/10 bg-white/5 px-3 py-2 text-xs font-medium leading-4 text-slate-200 transition hover:bg-white/10 hover:text-white focus:outline-none">
                                    <div>{{ Auth::user()->name }}</div>
                                    <div class="ms-1">
                                        <svg class="h-4 w-4 fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                        </svg>
                                    </div>
                                </button>
                            </x-slot>

                            <x-slot name="content">
                                <x-dropdown-link :href="route('profile.edit')">{{ __('Profile') }}</x-dropdown-link>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">{{ __('Log Out') }}</x-dropdown-link>
                                </form>
                            </x-slot>
                        </x-dropdown>
                    </div>
                </div>
            </div>

            @isset($header)
                <header class="border-b border-white/10 bg-slate-950/40 backdrop-blur">
                    <div class="mx-auto max-w-[1920px] px-3 py-3 sm:px-4 lg:px-5">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main class="pb-28 lg:pb-0">
                {{ $slot }}
            </main>

            <div
                x-data="mobileGlobalSearch('{{ route('search.suggestions') }}', '{{ route('search.index') }}')"
                class="lg:hidden"
            >
                <button
                    type="button"
                    @click="openSheet()"
                    class="fixed inset-x-4 bottom-4 z-40 flex items-center gap-3 rounded-full border border-white/10 bg-slate-950/90 px-5 py-4 text-left shadow-2xl shadow-slate-950/40 backdrop-blur-xl"
                >
                    <svg class="h-5 w-5 shrink-0 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m21 21-4.35-4.35m1.85-5.15a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z" />
                    </svg>
                    <span class="text-sm text-slate-300">Search people and churches</span>
                </button>

                <div
                    x-show="sheetOpen"
                    x-transition.opacity
                    class="fixed inset-0 z-50 bg-slate-950/70 backdrop-blur-sm"
                    style="display: none;"
                >
                    <div class="absolute inset-x-0 bottom-0 rounded-t-[2rem] border-t border-white/10 bg-slate-950/95 px-4 pb-8 pt-4 shadow-2xl shadow-slate-950/50">
                        <div class="mx-auto max-w-3xl">
                            <div class="mb-4 flex items-center justify-between">
                                <div>
                                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-300">Search</p>
                                    <h3 class="mt-1 text-xl font-semibold text-white">All search results</h3>
                                </div>
                                <button type="button" @click="closeSheet()" class="inline-flex h-11 w-11 items-center justify-center rounded-full border border-white/10 bg-white/5 text-slate-300 transition hover:bg-white/10 hover:text-white">
                                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <form @submit.prevent="submit()" class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-5 flex items-center text-slate-400">
                                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m21 21-4.35-4.35m1.85-5.15a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z" />
                                    </svg>
                                </span>
                                <input
                                    x-ref="mobileSearchInput"
                                    x-model="query"
                                    @keydown.arrow-down.prevent="moveNext()"
                                    @keydown.arrow-up.prevent="movePrevious()"
                                    @keydown.enter.prevent="submit()"
                                    @keydown.escape.prevent="closeSheet()"
                                    type="search"
                                    placeholder="Search people and churches"
                                    class="h-14 w-full rounded-full border border-sky-500/60 bg-slate-950/85 pl-14 pr-14 text-base text-slate-100 shadow-lg shadow-slate-950/20 placeholder:text-slate-400 focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-500/40"
                                >
                                <button
                                    x-show="query"
                                    x-transition.opacity
                                    type="button"
                                    @click="query = ''; results = []; activeIndex = -1; close()"
                                    class="absolute inset-y-0 right-5 flex items-center text-slate-400 hover:text-white"
                                >
                                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </form>

                            <div class="mt-4 max-h-[55vh] overflow-y-auto rounded-3xl border border-white/10 bg-slate-900/80">
                                <template x-if="loading">
                                    <div class="px-5 py-4 text-sm text-slate-400">Searching...</div>
                                </template>

                                <template x-if="!loading && query.trim().length >= 2 && results.length === 0">
                                    <div class="px-5 py-4 text-sm text-slate-400">No results found.</div>
                                </template>

                                <template x-if="!loading && query.trim().length < 2">
                                    <div class="px-5 py-4 text-sm text-slate-400">Type at least two characters to search.</div>
                                </template>

                                <div x-show="!loading && results.length > 0" class="divide-y divide-white/5">
                                    <template x-for="(result, index) in results" :key="`${result.type}-${result.id}`">
                                        <a
                                            :href="result.url"
                                            class="flex items-start gap-4 px-5 py-4 transition"
                                            :class="activeIndex === index ? 'bg-white/10' : 'hover:bg-white/5'"
                                            @mouseenter="activeIndex = index"
                                        >
                                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-sky-500/15 text-xs font-bold text-sky-200" x-text="result.icon"></div>
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center gap-3">
                                                    <p class="truncate text-base font-semibold text-white" x-html="result.title_html"></p>
                                                    <span class="rounded-full bg-white/10 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-300" x-text="result.badge"></span>
                                                </div>
                                                <p class="mt-1 text-sm text-slate-400" x-html="result.subtitle_html"></p>
                                                <p class="mt-1 text-[11px] font-medium uppercase tracking-[0.16em] text-sky-300" x-text="result.match_context"></p>
                                            </div>
                                        </a>
                                    </template>
                                </div>
                            </div>

                            <div class="mt-4 flex justify-end">
                                <button @click="submit()" type="button" class="crm-button-primary">See all results</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </body>
</html>
