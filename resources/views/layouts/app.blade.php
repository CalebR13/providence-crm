@php
    $crmShellUserKey = auth()->id() ?? 'guest';
    $crmShellStorageKey = 'crmSidebarCollapsed:'.$crmShellUserKey;
    $crmShellCookieName = 'crm_sidebar_collapsed_'.$crmShellUserKey;
    $crmSidebarInitiallyCollapsed = request()->cookie($crmShellCookieName) === 'collapsed';
    $crmUser = auth()->user();
    $crmUserInitials = collect(explode(' ', trim($crmUser?->name ?? '')))
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('') ?: 'NW';
@endphp<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-crm-sidebar-collapsed="{{ $crmSidebarInitiallyCollapsed ? 'true' : 'false' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'NW Bridge') }}</title>

        <link rel="icon" href="{{ asset('icon/nw bridge icon.svg') }}" type="image/svg+xml">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="any">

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
    <body x-data class="bg-slate-100 font-sans text-slate-900 antialiased">
        <div
            data-crm-main
            data-sidebar-cookie-name="{{ $crmShellCookieName }}"
            data-sidebar-storage-key="{{ $crmShellStorageKey }}"
            class="min-h-screen bg-[radial-gradient(circle_at_38%_-12%,_rgba(34,211,238,0.20),_transparent_34rem),radial-gradient(circle_at_95%_8%,_rgba(99,102,241,0.12),_transparent_28rem),linear-gradient(180deg,_#eef6f8_0%,_#f7fafc_24rem,_#f8fafc_100%)] {{ $crmSidebarInitiallyCollapsed ? 'lg:pl-16' : 'lg:pl-56' }}"
            :class="$store.shell.sidebarCollapsed ? 'lg:!pl-16' : 'lg:!pl-56'"
        >
            @include('layouts.navigation')

            <div class="crm-print-exclude sticky top-0 z-40 hidden border-b border-white/60 bg-slate-900/90 shadow-sm shadow-slate-950/10 backdrop-blur-xl lg:block">
                <div class="mx-auto flex max-w-[1920px] items-center justify-between gap-4 px-4 py-2 xl:px-5">
                    <div class="w-44"></div>

                    <div class="min-w-0 flex-1">
                        <div class="mx-auto flex max-w-3xl items-center gap-2">
                            <div
                                x-data="globalSearch('{{ route('search.suggestions') }}', '{{ route('search.index') }}')"
                                @click.outside="close()"
                                class="relative min-w-0 flex-1"
                            >
                                <form @submit.prevent="submit()" class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-5 flex items-center text-slate-400">
                                        <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m21 21-4.35-4.35m1.85-5.15a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z" />
                                        </svg>
                                    </span>
                                    <input
                                        x-ref="searchInput"
                                        x-model="query"
                                        @focus="if (query.trim().length >= 2) resultsOpen = true"
                                        @keydown.arrow-down.prevent="moveNext()"
                                        @keydown.arrow-up.prevent="movePrevious()"
                                        @keydown.enter.prevent="submit()"
                                        @keydown.escape.prevent="close()"
                                        type="text"
                                        placeholder="Search people and churches"
                                        class="h-11 w-full rounded-xl border border-cyan-300/45 bg-slate-950/70 pl-12 pr-24 text-sm text-slate-100 shadow-lg shadow-slate-950/15 placeholder:text-slate-400 focus:border-cyan-300 focus:outline-none focus:ring-2 focus:ring-cyan-400/30"
                                    >
                                    <span
                                        x-show="!query"
                                        class="pointer-events-none absolute inset-y-0 right-4 flex items-center gap-1 text-[11px] font-semibold text-slate-400"
                                    >
                                        <kbd class="rounded-md border border-white/10 bg-white/5 px-1.5 py-0.5 font-sans leading-none text-slate-300 shadow-sm">Ctrl</kbd>
                                        <kbd class="rounded-md border border-white/10 bg-white/5 px-1.5 py-0.5 font-sans leading-none text-slate-300 shadow-sm">K</kbd>
                                    </span>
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
                                    class="absolute left-0 right-0 top-full mt-2 overflow-hidden rounded-2xl border border-white/10 bg-slate-900/95 shadow-2xl shadow-slate-950/40 backdrop-blur"
                                    style="display: none;"
                                >
                                    <div class="border-b border-white/10 px-4 py-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-300">
                                        All search results
                                    </div>

                                    <template x-if="loading">
                                        <div class="px-4 py-3 text-sm text-slate-400">Searching...</div>
                                    </template>

                                    <template x-if="!loading && results.length === 0">
                                        <div class="px-4 py-3 text-sm text-slate-400">No results found.</div>
                                    </template>

                                    <div x-show="!loading && results.length > 0" class="max-h-[24rem] overflow-y-auto">
                                        <template x-for="(result, index) in results" :key="`${result.type}-${result.id}`">
                                            <a
                                                :href="result.url"
                                                class="flex items-start gap-3 border-b border-white/5 px-4 py-2.5 transition last:border-b-0"
                                                :class="activeIndex === index ? 'bg-white/10' : 'hover:bg-white/5'"
                                                @mouseenter="activeIndex = index"
                                            >
                                                <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-cyan-400/15 text-[10px] font-bold text-cyan-100" x-text="result.icon"></div>
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex items-center gap-2">
                                                        <p class="truncate text-sm font-semibold text-white" x-html="result.title_html"></p>
                                                        <span class="rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-300" x-text="result.badge"></span>
                                                    </div>
                                                    <p class="mt-0.5 truncate text-xs text-slate-400" x-html="result.subtitle_html"></p>
                                                    <p class="mt-0.5 text-[10px] font-medium uppercase tracking-[0.14em] text-cyan-300" x-text="result.match_context"></p>
                                                </div>
                                            </a>
                                        </template>
                                    </div>

                                    <div class="border-t border-white/10 px-4 py-2 text-right">
                                        <button @click="showAllResults()" type="button" class="text-sm font-semibold text-sky-300 hover:text-white">See all results</button>
                                    </div>
                                </div>
                            </div>

                            <x-dropdown align="right" width="w-56" contentClasses="overflow-hidden rounded-2xl border border-white/10 bg-slate-900/95 p-1 shadow-2xl shadow-slate-950/35 backdrop-blur-xl">
                                <x-slot name="trigger">
                                    <button type="button" :aria-label="open ? 'Close quick add' : 'Quick add'" :title="open ? 'Close quick add' : 'Quick add'" class="group relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-violet-300/35 bg-slate-950/70 text-violet-100 shadow-lg shadow-slate-950/20 ring-1 ring-white/10 transition hover:border-violet-300/70 hover:bg-violet-500/20 hover:text-white hover:shadow-violet-500/25 focus:outline-none focus:ring-2 focus:ring-violet-400/50">
                                        <span class="absolute inset-1 rounded-full bg-violet-400/15 opacity-0 blur-sm transition group-hover:opacity-100"></span>
                                        <x-lucide-plus x-show="!open" x-transition:enter="transition duration-150 ease-out" x-transition:enter-start="scale-75 rotate-90 opacity-0" x-transition:enter-end="scale-100 rotate-0 opacity-100" x-transition:leave="transition duration-100 ease-in" x-transition:leave-start="scale-100 rotate-0 opacity-100" x-transition:leave-end="scale-75 -rotate-90 opacity-0" class="relative h-5 w-5" />
                                        <x-lucide-x x-cloak x-show="open" x-transition:enter="transition duration-150 ease-out" x-transition:enter-start="scale-75 -rotate-90 opacity-0" x-transition:enter-end="scale-100 rotate-0 opacity-100" x-transition:leave="transition duration-100 ease-in" x-transition:leave-start="scale-100 rotate-0 opacity-100" x-transition:leave-end="scale-75 rotate-90 opacity-0" class="absolute h-5 w-5" />
                                    </button>
                                </x-slot>

                                <x-slot name="content">
                                    <div class="p-1" @click.capture="open = false">
                                        @if (auth()->user()?->canEditSegment('recruiting'))
                                            <a href="{{ route('recruiting.intake.create') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-200 transition hover:bg-white/10 hover:text-white focus:bg-white/10 focus:outline-none">
                                                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-cyan-400/15 text-cyan-100">
                                                    <x-lucide-user-plus class="h-4 w-4" />
                                                </span>
                                                <span>Recruit</span>
                                            </a>
                                        @endif
                                        @can(App\Support\PermissionCatalog::PEOPLE_EDIT)
                                        <a href="{{ route('people.create') }}" hx-get="{{ route('people.drawer.create') }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people.create" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-200 transition hover:bg-white/10 hover:text-white focus:bg-white/10 focus:outline-none">
                                            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-cyan-400/15 text-cyan-100">
                                                <x-lucide-user-plus class="h-4 w-4" />
                                            </span>
                                            <span>Person</span>
                                        </a>
                                        @endcan
                                        @can(App\Support\PermissionCatalog::CHURCHES_EDIT)
                                        <a href="{{ route('churches.create') }}" hx-get="{{ route('churches.drawer.create') }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches.create" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-200 transition hover:bg-white/10 hover:text-white focus:bg-white/10 focus:outline-none">
                                            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-cyan-400/15 text-cyan-100">
                                                <x-lucide-church class="h-4 w-4" />
                                            </span>
                                            <span>Church</span>
                                        </a>
                                        @endcan
                                        @can(App\Support\PermissionCatalog::PEOPLE_EDIT)
                                        <a href="{{ route('activities.create') }}" hx-get="{{ route('activities.drawer.create') }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="activities.create" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-200 transition hover:bg-white/10 hover:text-white focus:bg-white/10 focus:outline-none">
                                            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-cyan-400/15 text-cyan-100">
                                                <x-lucide-calendar-plus class="h-4 w-4" />
                                            </span>
                                            <span>Activity</span>
                                        </a>
                                        @endcan
                                    </div>
                                </x-slot>
                            </x-dropdown>
                        </div>
                    </div>

                    <div class="flex w-72 items-center justify-end gap-2">
                        <x-dropdown align="right" width="w-72" contentClasses="overflow-hidden rounded-2xl border border-white/10 bg-slate-900/95 p-1 shadow-2xl shadow-slate-950/35 backdrop-blur-xl">
                            <x-slot name="trigger">
                                <button type="button" class="group inline-flex max-w-full items-center gap-2 rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-left text-sm font-medium text-slate-200 shadow-sm transition hover:border-cyan-300/30 hover:bg-white/10 hover:text-white focus:outline-none focus:ring-2 focus:ring-cyan-400/40">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-white/10 bg-white/10 text-[11px] font-black tracking-tight text-slate-200 ring-1 ring-white/5">
                                        {{ $crmUserInitials }}
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block truncate text-xs font-semibold leading-tight text-white">{{ $crmUser->name }}</span>
                                        <span class="block truncate text-[11px] leading-tight text-slate-400 group-hover:text-slate-300">Account</span>
                                    </span>
                                    <div class="shrink-0 text-slate-400 transition group-hover:text-white">
                                        <x-lucide-chevron-down class="h-4 w-4" />
                                    </div>
                                </button>
                            </x-slot>

                            <x-slot name="content">
                                <div class="border-b border-white/10 px-3 py-3">
                                    <div class="flex items-center gap-3">
                                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-300 via-sky-400 to-indigo-500 text-xs font-black tracking-tight text-slate-950 ring-1 ring-white/20">
                                            {{ $crmUserInitials }}
                                        </div>
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-semibold text-white">{{ $crmUser->name }}</p>
                                            <p class="truncate text-xs text-slate-400">{{ $crmUser->email }}</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="p-1">
                                    @can(App\Support\PermissionCatalog::USERS_MANAGE)
                                        <a href="{{ route('admin.users.index') }}" class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium text-slate-200 transition hover:bg-white/10 hover:text-white focus:bg-white/10 focus:outline-none">
                                            <x-lucide-users class="h-4 w-4 text-slate-400" />
                                            {{ __('Users') }}
                                        </a>
                                    @endcan

                                    <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium text-slate-200 transition hover:bg-white/10 hover:text-white focus:bg-white/10 focus:outline-none">
                                        <x-lucide-user class="h-4 w-4 text-slate-400" />
                                        {{ __('Profile settings') }}
                                    </a>
                                </div>

                                <form method="POST" action="{{ route('logout') }}" class="border-t border-white/10 p-1">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left text-sm font-medium text-rose-100 transition hover:bg-rose-500/15 hover:text-white focus:bg-rose-500/15 focus:outline-none">
                                        <x-lucide-log-out class="h-4 w-4 text-rose-300" />
                                        {{ __('Log out') }}
                                    </button>
                                </form>
                            </x-slot>
                        </x-dropdown>
                    </div>
                </div>
            </div>

            @isset($header)
                <header class="crm-print-exclude border-b border-white/70 bg-slate-900/90 shadow-sm shadow-slate-950/10 backdrop-blur-xl">
                    <div class="mx-auto max-w-[1920px] px-3 py-3 sm:px-4 lg:px-5">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main class="pb-28 lg:pb-0">
                {{ $slot }}
            </main>

            <div
                id="record-drawer"
                class="crm-print-exclude"
                @if (auth()->user()?->canEditSegment('recruiting')) data-recruiting-intake-create-url="{{ route('recruiting.intake.drawer.create') }}" @endif
                @can(App\Support\PermissionCatalog::PEOPLE_EDIT) data-people-create-url="{{ route('people.drawer.create') }}" @endcan
                @if (auth()->user()?->can(App\Support\PermissionCatalog::PEOPLE_EDIT) && auth()->user()?->canEditSegment('academic')) data-people-create-academic-url="{{ route('people.drawer.create', ['profile' => 'academic']) }}" @endif
                @if (auth()->user()?->can(App\Support\PermissionCatalog::PEOPLE_EDIT) && auth()->user()?->canEditSegment('ministry')) data-people-create-ministry-url="{{ route('people.drawer.create', ['profile' => 'ministry']) }}" @endif
                @if (auth()->user()?->can(App\Support\PermissionCatalog::PEOPLE_EDIT) && auth()->user()?->canEditSegment('guest_speakers')) data-people-create-guest-speaker-url="{{ route('people.drawer.create', ['profile' => 'guest_speaker']) }}" @endif
                @can(App\Support\PermissionCatalog::CHURCHES_EDIT) data-churches-create-url="{{ route('churches.drawer.create') }}" @endcan
                @can(App\Support\PermissionCatalog::PEOPLE_EDIT) data-activities-create-url="{{ route('activities.drawer.create') }}" @endcan
                @can(App\Support\PermissionCatalog::USERS_MANAGE) data-admin-users-create-url="{{ route('admin.users.drawer.create') }}" @endcan
                data-people-drawer-url-template="{{ route('people.drawer', ['person' => '__ID__']) }}"
                data-churches-drawer-url-template="{{ route('churches.drawer', ['church' => '__ID__']) }}"
                @if (auth()->user()?->canAccessSegment('guest_speakers')) data-event-speakers-drawer-url-template="{{ route('event-speakers.drawer', ['eventSpeaker' => '__ID__']) }}" @endif
                @if (auth()->user()?->canAccessSegment('campaigns')) data-campaign-members-drawer-url-template="{{ route('campaign-members.drawer', ['campaignMember' => '__ID__']) }}" @endif
            ></div>

            <div
                x-data="mobileGlobalSearch('{{ route('search.suggestions') }}', '{{ route('search.index') }}')"
                class="crm-print-exclude lg:hidden"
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
                    <div class="absolute inset-x-0 bottom-0 rounded-t-[2rem] border-t border-white/10 bg-slate-900/95 px-4 pb-8 pt-4 shadow-2xl shadow-slate-950/50">
                        <div class="mx-auto max-w-3xl">
                            <div class="mb-4 flex items-center justify-between">
                                <div>
                                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-cyan-300">Search</p>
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
                                    type="text"
                                    placeholder="Search people and churches"
                                    class="h-14 w-full rounded-full border border-cyan-300/45 bg-slate-950/70 pl-14 pr-14 text-base text-slate-100 shadow-lg shadow-slate-950/20 placeholder:text-slate-400 focus:border-cyan-300 focus:outline-none focus:ring-2 focus:ring-cyan-400/30"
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
                                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-cyan-400/15 text-xs font-bold text-cyan-100" x-text="result.icon"></div>
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center gap-3">
                                                    <p class="truncate text-base font-semibold text-white" x-html="result.title_html"></p>
                                                    <span class="rounded-full bg-white/10 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-300" x-text="result.badge"></span>
                                                </div>
                                                <p class="mt-1 text-sm text-slate-400" x-html="result.subtitle_html"></p>
                                                <p class="mt-1 text-[11px] font-medium uppercase tracking-[0.16em] text-cyan-300" x-text="result.match_context"></p>
                                            </div>
                                        </a>
                                    </template>
                                </div>
                            </div>

                            <div class="mt-4 flex justify-end">
                                <button @click="showAllResults()" type="button" class="crm-button-primary">See all results</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </body>
</html>
