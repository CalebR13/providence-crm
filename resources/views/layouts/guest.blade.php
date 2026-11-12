<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#020617">

        <title>{{ config('app.name', 'NW Bridge') }}</title>

        <link rel="icon" href="{{ asset('icon/nw bridge icon.svg') }}" type="image/svg+xml">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="any">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:300,400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-950 font-sans text-slate-100 antialiased">
        <div class="guest-backdrop flex flex-col">
            <header class="mx-auto flex w-full max-w-6xl items-center justify-between px-5 py-6 sm:px-8">
                <a href="{{ url('/') }}" class="flex items-center gap-3 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-cyan-300">
                    <img src="{{ asset('icon/nw bridge icon.svg') }}" alt="" class="h-8 w-8">
                    <span class="text-base font-semibold tracking-tight text-white">NW Bridge</span>
                </a>
            </header>

            <div class="mx-auto grid w-full max-w-6xl flex-1 items-center gap-10 px-5 pb-16 sm:px-8 lg:grid-cols-[1.1fr_0.9fr] lg:gap-16">
                <section class="hidden lg:block" aria-hidden="true">
                    <p class="guest-rise text-[11px] font-semibold uppercase tracking-[0.28em] text-cyan-200/70">Making connections</p>
                    <p class="guest-rise mt-5 max-w-md text-4xl font-light leading-tight tracking-tight text-white" style="--rise-delay: 120ms">
                        Never lose track of
                        <span class="bg-gradient-to-r from-cyan-200 via-sky-300 to-indigo-300 bg-clip-text font-medium text-transparent">a single connection.</span>
                    </p>
                    <p class="guest-rise mt-4 max-w-sm text-base leading-7 text-slate-400" style="--rise-delay: 200ms">
                        Your people, churches, and next steps are right where you left them.
                    </p>
                    <x-bridge-span class="-ml-8 mt-12 h-auto w-full max-w-xl" />
                </section>

                <main class="guest-rise mx-auto w-full max-w-md" style="--rise-delay: 200ms">
                    <div class="guest-card p-7 sm:p-9">
                        {{ $slot }}
                    </div>
                </main>
            </div>

            <footer class="mx-auto flex w-full max-w-6xl items-center justify-between px-5 py-8 text-xs text-slate-600 sm:px-8">
                <span>&copy; {{ now()->year }} NW Bridge</span>
                <span>Need an account? Ask your team for an invite.</span>
            </footer>
        </div>
    </body>
</html>
