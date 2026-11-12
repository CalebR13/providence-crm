<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#020617">

        <title>{{ config('app.name', 'NW Bridge') }}</title>

        <link rel="icon" href="{{ asset('icon/nw bridge icon.svg') }}" type="image/svg+xml">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="any">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:300,400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-950 font-sans text-slate-100 antialiased">
        <div class="guest-backdrop flex flex-col">
            <header class="mx-auto flex w-full max-w-6xl items-center justify-between px-5 py-6 sm:px-8">
                <a href="{{ url('/') }}" class="flex items-center gap-3 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-cyan-300">
                    <img src="{{ asset('icon/nw bridge icon.svg') }}" alt="" class="h-8 w-8">
                    <span class="text-base font-semibold tracking-tight text-white">NW Bridge</span>
                </a>

                <a href="{{ route('login') }}" class="group inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium text-slate-300 transition hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-cyan-300">
                    Sign in
                    <x-lucide-arrow-right class="h-4 w-4 transition group-hover:translate-x-0.5" />
                </a>
            </header>

            <main class="mx-auto flex w-full max-w-6xl flex-1 flex-col items-center px-5 pt-10 text-center sm:px-8 sm:pt-14 lg:pt-16">
                <p class="guest-rise inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/[0.03] px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.28em] text-cyan-200/80">
                    <span class="h-1.5 w-1.5 rounded-full bg-cyan-300 shadow-[0_0_8px_2px_rgba(103,232,249,0.5)]"></span>
                    Making connections
                </p>

                <h1 class="guest-rise mt-7 max-w-3xl text-4xl font-light tracking-tight text-white sm:text-6xl sm:leading-[1.05]" style="--rise-delay: 120ms">
                    Never lose track of
                    <span class="bg-gradient-to-r from-cyan-200 via-sky-300 to-indigo-300 bg-clip-text font-medium text-transparent">a single connection.</span>
                </h1>

                <p class="guest-rise mt-6 max-w-xl text-base leading-7 text-slate-400 sm:text-lg sm:leading-8" style="--rise-delay: 240ms">
                    See who you've talked to, what you said, and who's waiting to hear back. All in one place.
                </p>

                <div class="guest-rise mt-9 flex flex-col items-center gap-4 sm:flex-row" style="--rise-delay: 360ms">
                    <a href="{{ route('login') }}" class="guest-button min-w-40">
                        Sign in
                        <x-lucide-arrow-right class="h-4 w-4" />
                    </a>
                    <span class="text-sm text-slate-500">New here? Ask your team for an invite.</span>
                </div>

                <div class="relative mt-14 w-full max-w-4xl sm:mt-16">
                    <x-bridge-span class="h-auto w-full" />
                </div>

                <dl class="guest-rise -mt-4 grid w-full max-w-4xl gap-px overflow-hidden rounded-2xl border border-white/[0.07] bg-white/[0.07] text-left sm:-mt-10 sm:grid-cols-3" style="--rise-delay: 1400ms">
                    @foreach ([
                        ['users', 'Know everyone', 'Every name comes with notes and history, so you never start from scratch.'],
                        ['church', 'Stay close to churches', 'See who the pastor is and how you know them before you pick up the phone.'],
                        ['route', 'Never miss a next step', 'Bridge shows you who needs a call, an email, or a visit today.'],
                    ] as [$icon, $title, $copy])
                        <div class="bg-slate-950/80 p-6 backdrop-blur">
                            <dt class="flex items-center gap-2.5 text-sm font-semibold text-white">
                                <x-dynamic-component :component="'lucide-'.$icon" class="h-4 w-4 text-cyan-300/80" />
                                {{ $title }}
                            </dt>
                            <dd class="mt-2 text-sm leading-6 text-slate-400">{{ $copy }}</dd>
                        </div>
                    @endforeach
                </dl>
            </main>

            <footer class="mx-auto mt-16 w-full max-w-6xl px-5 py-8 text-xs text-slate-600 sm:px-8">
                &copy; {{ now()->year }} NW Bridge
            </footer>
        </div>
    </body>
</html>
