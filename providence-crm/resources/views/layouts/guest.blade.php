<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Providence CRM') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-slate-100 antialiased">
        <div class="flex min-h-screen flex-col items-center justify-center bg-[radial-gradient(circle_at_top,_rgba(56,189,248,0.16),_transparent_30%),linear-gradient(180deg,_#020617_0%,_#111827_100%)] px-6 py-10">
            <div class="text-center">
                <a href="/">
                    <x-application-logo class="mx-auto h-16 w-auto" />
                </a>
                <p class="mt-4 text-sm uppercase tracking-[0.35em] text-sky-200/80">Recruiting and relationship management</p>
            </div>

            <div class="mt-8 w-full overflow-hidden rounded-2xl border border-white/10 bg-slate-900/80 px-6 py-6 shadow-2xl shadow-slate-950/40 backdrop-blur sm:max-w-md">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
