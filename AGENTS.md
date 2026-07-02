# Agent Notes

## Commands

Use `ddev` for PHP and npm commands, e.g. `ddev php`, `ddev composer`, `ddev artisan`, and `ddev npm`.

## Database Safety

Never run fresh migrations, database wipes, or seed commands that could wipe or overwrite data without asking first.

## Icons

Use Lucide icons for new UI icons. This matches the icon family used by `../volunteers.nwbbc.com/mobile-app`, which uses `@lucide/vue`.

For this Laravel Blade app, use `mallardduck/blade-lucide-icons` server-side Blade components, e.g. `<x-lucide-arrow-up class="h-4 w-4" />`. Do not hand-code custom SVG paths for Lucide icons unless the package does not include the needed icon.
