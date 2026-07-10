<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'NW Bridge') }}</title>

        <link rel="icon" href="{{ asset('icon/nw bridge icon.svg') }}" type="image/svg+xml">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="any">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-950 font-sans text-slate-100 antialiased">
        <div class="min-h-screen overflow-hidden bg-[radial-gradient(circle_at_14%_13%,_rgba(86,197,241,0.16),_transparent_29rem),radial-gradient(circle_at_34%_36%,_rgba(37,99,235,0.12),_transparent_34rem),radial-gradient(circle_at_88%_8%,_rgba(30,64,175,0.26),_transparent_32rem),linear-gradient(135deg,_#020617_0%,_#0f172a_48%,_#111c4e_100%)] px-4 py-6 sm:px-6 lg:px-8">
            <div class="mx-auto grid min-h-[calc(100vh-3rem)] w-full max-w-6xl items-center gap-8 lg:grid-cols-[1.05fr_0.95fr] lg:gap-12">
                <section class="hidden lg:block">
                    <a href="/" class="inline-flex w-96 max-w-full rounded-full focus:outline-none focus:ring-2 focus:ring-cyan-300 focus:ring-offset-2 focus:ring-offset-slate-950">
                        <img src="{{ asset('icon/NW Logo Bridge v2.svg') }}" alt="NW Bridge" class="h-auto w-full object-contain object-left" style="filter: drop-shadow(0 0 14px rgba(86, 197, 241, 0.16)) drop-shadow(0 16px 30px rgba(2, 6, 23, 0.32));">
                    </a>

                    <div class="mt-6 max-w-xl">
                        <p class="text-sm font-semibold uppercase tracking-[0.32em] text-cyan-200/80">Making Connections</p>
                        <h1 class="mt-5 text-5xl font-semibold tracking-tight text-white xl:text-6xl">Connect people, churches, and follow-up in one place.</h1>
                        <p class="mt-6 max-w-lg text-base leading-8 text-slate-300">NW Bridge keeps recruiting relationships organized so your team can see the next step, track ministry connections, and move conversations forward.</p>
                    </div>

                    <div class="mt-12 grid max-w-xl gap-4 sm:grid-cols-3">
                        <div class="rounded-3xl border border-white/10 bg-white/5 p-5 shadow-xl shadow-slate-950/10 backdrop-blur">
                            <div class="text-2xl font-semibold text-white">People</div>
                            <p class="mt-2 text-sm leading-6 text-slate-400">Keep contacts and context together.</p>
                        </div>
                        <div class="rounded-3xl border border-white/10 bg-white/5 p-5 shadow-xl shadow-slate-950/10 backdrop-blur">
                            <div class="text-2xl font-semibold text-white">Churches</div>
                            <p class="mt-2 text-sm leading-6 text-slate-400">Understand every relationship.</p>
                        </div>
                        <div class="rounded-3xl border border-white/10 bg-white/5 p-5 shadow-xl shadow-slate-950/10 backdrop-blur">
                            <div class="text-2xl font-semibold text-white">Follow-up</div>
                            <p class="mt-2 text-sm leading-6 text-slate-400">Know what needs attention next.</p>
                        </div>
                    </div>
                </section>

                <main class="mx-auto flex w-full max-w-md flex-col gap-7 py-8 sm:py-10 lg:max-w-lg">
                    <div class="text-center lg:hidden">
                        <a href="/" class="inline-flex w-72 max-w-full rounded-full focus:outline-none focus:ring-2 focus:ring-cyan-300 focus:ring-offset-2 focus:ring-offset-slate-950">
                            <img src="{{ asset('icon/NW Logo Bridge v2.svg') }}" alt="NW Bridge" class="h-auto w-full object-contain" style="filter: drop-shadow(0 0 14px rgba(86, 197, 241, 0.16)) drop-shadow(0 16px 30px rgba(2, 6, 23, 0.32));">
                        </a>
                        <p class="mt-5 text-sm font-medium leading-6 text-slate-300">Connect people, churches, and follow-up in one place.</p>
                    </div>

                    <div class="relative overflow-hidden rounded-[2rem] border border-white/10 bg-slate-900/85 p-6 shadow-2xl shadow-slate-950/40 backdrop-blur-xl sm:p-8">
                        <div class="pointer-events-none absolute inset-x-8 top-0 h-px bg-gradient-to-r from-transparent via-cyan-200/70 to-transparent"></div>
                        {{ $slot }}
                    </div>
                </main>
            </div>
        </div>
    </body>
</html>
