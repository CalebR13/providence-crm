@props(['active'])

<div class="crm-shell">
    <div class="grid gap-6 lg:grid-cols-[16rem_1fr]">
        <aside class="crm-panel h-fit overflow-hidden">
            <div class="border-b border-slate-200 px-5 py-4">
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-sky-600">Settings</p>
                <h3 class="mt-1 text-lg font-semibold text-slate-950">Administration</h3>
            </div>
            <nav class="space-y-1 p-3">
                @can(App\Support\PermissionCatalog::GENERAL_SETTINGS_MANAGE)
                <a href="{{ route('admin.settings.general.edit') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'general',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'general',
                ])>
                    <x-lucide-settings class="h-4 w-4" />
                    <span>General</span>
                </a>
                @endcan
                @can(App\Support\PermissionCatalog::TAGS_MANAGE)
                <a href="{{ route('admin.settings.tags.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'tags',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'tags',
                ])>
                    <x-lucide-tags class="h-4 w-4" />
                    <span>Tags</span>
                </a>
                @endcan
                @can(App\Support\PermissionCatalog::ACTIVITY_TYPES_MANAGE)
                <a href="{{ route('admin.settings.activity-types.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'activity-types',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'activity-types',
                ])>
                    <x-lucide-activity class="h-4 w-4" />
                    <span>Activities</span>
                </a>
                @endcan
                @can(App\Support\PermissionCatalog::EVENTS_EDIT)
                <a href="{{ route('admin.settings.events.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'events',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'events',
                ])>
                    <x-lucide-calendar-days class="h-4 w-4" />
                    <span>Events</span>
                </a>
                @endcan
                @can(App\Support\PermissionCatalog::USERS_MANAGE)
                <a href="{{ route('admin.settings.users.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'users',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'users',
                ])>
                    <x-lucide-users class="h-4 w-4" />
                    <span>Users</span>
                </a>
                @endcan
                @can(App\Support\PermissionCatalog::INTEGRATION_CREDENTIALS_MANAGE)
                <a href="{{ route('admin.settings.integration-credentials.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'integration-credentials',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'integration-credentials',
                ])>
                    <x-lucide-key-round class="h-4 w-4" />
                    <span>Integration Credentials</span>
                </a>
                <a href="{{ route('admin.settings.old-paths-registrations.index') }}" @class([
                    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
                    'bg-sky-50 text-sky-800 ring-1 ring-sky-100' => $active === 'old-paths-registrations',
                    'text-slate-600 hover:bg-slate-50 hover:text-slate-950' => $active !== 'old-paths-registrations',
                ])>
                    <x-lucide-receipt-text class="h-4 w-4" />
                    <span>Old Paths Receipts</span>
                </a>
                @endcan
            </nav>
        </aside>

        <div class="min-w-0 space-y-6">
            {{ $slot }}
        </div>
    </div>
</div>
