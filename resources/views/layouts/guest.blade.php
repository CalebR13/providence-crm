<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'NW Connect') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-100 font-sans text-slate-100 antialiased">
        <div class="min-h-screen bg-[radial-gradient(circle_at_50%_-10%,_rgba(34,211,238,0.24),_transparent_34rem),radial-gradient(circle_at_90%_12%,_rgba(99,102,241,0.14),_transparent_26rem),linear-gradient(180deg,_#eef6f8_0%,_#f8fafc_100%)] px-4 py-8 sm:px-6 lg:px-8">
            <div class="mx-auto flex min-h-[calc(100vh-4rem)] w-full max-w-lg flex-col items-center justify-center gap-8 py-10 sm:min-h-[calc(100vh-5rem)]">
                <div class="text-center">
                    <a href="/" class="inline-flex rounded-3xl border border-white/10 bg-slate-900/95 px-5 py-4 shadow-xl shadow-slate-950/20">
                        <x-application-logo class="justify-center" />
                    </a>
                    <p class="mt-5 text-xs font-semibold uppercase leading-6 tracking-[0.28em] text-slate-500 sm:tracking-[0.35em]">Recruiting and relationship management</p>
                </div>

                <div class="w-full overflow-hidden rounded-3xl border border-white/20 bg-slate-900/90 p-6 shadow-2xl shadow-slate-950/20 backdrop-blur sm:p-8">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </body>
</html>
