<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · {{ config('app.name', 'NW Bridge') }}</title>
    <style>
        :root { color-scheme: light dark; --bg: #f1f5f9; --card: #ffffff; --text: #0f172a; --muted: #475569; --border: #e2e8f0; --accent: #0369a1; --accent-text: #ffffff; --icon-bg: #e0f2fe; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #020617; --card: #0f172a; --text: #f1f5f9; --muted: #94a3b8; --border: #1e293b; --accent: #38bdf8; --accent-text: #020617; --icon-bg: #0c4a6e; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; line-height: 1.5; }
        main { width: 100%; max-width: 28rem; background: var(--card); border: 1px solid var(--border); border-radius: 1rem; padding: 2rem 1.5rem; text-align: center; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08); }
        .icon { display: inline-flex; align-items: center; justify-content: center; width: 3rem; height: 3rem; border-radius: 9999px; background: var(--icon-bg); color: var(--accent); margin-bottom: 1rem; }
        .icon svg { width: 1.5rem; height: 1.5rem; }
        h1 { font-size: 1.375rem; line-height: 1.3; margin: 0 0 0.5rem; }
        p { margin: 0.5rem 0 0; color: var(--muted); }
        strong { color: var(--text); word-break: break-all; }
        form { margin-top: 1.5rem; }
        button { width: 100%; min-height: 2.75rem; border: 0; border-radius: 0.625rem; padding: 0.625rem 1rem; background: var(--accent); color: var(--accent-text); font: inherit; font-weight: 600; cursor: pointer; }
        button:focus-visible { outline: 3px solid var(--accent); outline-offset: 3px; }
        .fine { font-size: 0.875rem; margin-top: 1.25rem; }
    </style>
</head>
<body>
    <main>
        @yield('content')
    </main>
</body>
</html>
