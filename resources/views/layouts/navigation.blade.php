@php
    $currentUser = auth()->user();
    $segmentsRoute = match ($currentUser?->firstAccessibleSegmentScopeKey()) {
        App\Models\SegmentScope::RECRUITING => route('recruiting.index'),
        App\Models\SegmentScope::ACADEMIC => route('segments.academic.index'),
        App\Models\SegmentScope::MINISTRY => route('segments.ministry.index'),
        App\Models\SegmentScope::GUEST_SPEAKERS => route('segments.guest-speakers.index'),
        App\Models\SegmentScope::CAMPAIGNS => route('campaigns.index'),
        default => null,
    };
    $canAccessCampaigns = $currentUser && ($currentUser->canEditSegment(App\Models\SegmentScope::CAMPAIGNS)
        || App\Models\Campaign::query()->whereHas('callers', fn ($query) => $query->whereKey($currentUser->id))->exists());
    $settingsPermissions = [
        App\Support\PermissionCatalog::GENERAL_SETTINGS_MANAGE,
        App\Support\PermissionCatalog::TAGS_MANAGE,
        App\Support\PermissionCatalog::ACTIVITY_TYPES_MANAGE,
        App\Support\PermissionCatalog::EVENTS_EDIT,
        App\Support\PermissionCatalog::USERS_MANAGE,
        App\Support\PermissionCatalog::INTEGRATION_CREDENTIALS_MANAGE,
    ];
    $canAccessSettings = $currentUser && collect($settingsPermissions)->contains(fn ($permission) => $currentUser->can($permission));
    $showAdmin = $canAccessSettings || $currentUser?->can(App\Support\PermissionCatalog::DATA_QUALITY_VIEW) || $currentUser?->can(App\Support\PermissionCatalog::IMPORTS_MANAGE);
@endphp

<nav x-data="{ open: false }" class="crm-print-exclude relative z-50">
    <aside
        data-crm-sidebar
        class="fixed inset-y-0 left-0 hidden flex-col border-r border-white/10 bg-slate-900/95 py-4 shadow-2xl shadow-slate-950/20 backdrop-blur-xl lg:flex {{ $crmSidebarInitiallyCollapsed ? 'w-16 px-2' : 'w-56 px-3' }}"
        :class="$store.shell.sidebarCollapsed ? '!w-16 !px-2' : '!w-56 !px-3'"
    >
        <div class="flex items-center justify-between gap-2" :class="$store.shell.sidebarCollapsed ? 'justify-center' : 'justify-between'">
            <a href="{{ route('dashboard') }}" class="min-w-0 flex-1">
                <div data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">
                    <div class="flex min-w-0 flex-col px-3 text-white">
                        <div class="h-12 w-full overflow-hidden">
                            <img src="{{ asset('icon/NW Logo Bridge v2.svg') }}" alt="NW Bridge" class="h-20 w-full -translate-y-4 object-contain object-left">
                        </div>
                        <div class="min-w-0">
                            <div class="truncate text-[10px] font-semibold uppercase tracking-[0.18em] text-cyan-100/65">Making Connections</div>
                        </div>
                    </div>
                </div>
                <div data-crm-sidebar-collapsed="flex" x-show="$store.shell.sidebarCollapsed" class="flex h-10 w-10 items-center justify-center" style="display: none;">
                    <img src="{{ asset('icon/nw bridge icon.svg') }}" alt="NW Bridge" class="h-full w-full object-contain">
                </div>
            </a>

            <button
                type="button"
                @click="$store.shell.toggleSidebar()"
                class="hidden h-9 w-9 items-center justify-center rounded-xl border border-white/10 bg-white/5 text-slate-300 transition hover:bg-white/10 hover:text-white lg:inline-flex"
                :class="$store.shell.sidebarCollapsed ? 'absolute -right-4 top-4' : ''"
                :title="$store.shell.sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
            >
                <x-lucide-chevron-left class="h-4 w-4" ::class="$store.shell.sidebarCollapsed ? 'rotate-180' : ''" />
            </button>
        </div>

        <div class="mt-6">
            <p data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed" class="px-3 text-xs font-semibold uppercase tracking-[0.3em] text-slate-500">Workspace</p>
            <div class="mt-2 space-y-1">
                <a href="{{ route('dashboard') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('dashboard') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Dashboard' : ''">
                    <span class="crm-sidebar-icon">
                        <x-lucide-layout-dashboard class="h-4 w-4" />
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Dashboard</span>
                </a>
                @if ($segmentsRoute)
                    <a href="{{ $segmentsRoute }}" data-crm-sidebar-link class="crm-sidebar-link {{ ((request()->routeIs('recruiting.*') && ! request()->routeIs('recruiting.intake.*')) || request()->routeIs('segments.*')) ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Segments' : ''">
                        <span class="crm-sidebar-icon">
                            <x-lucide-layers class="h-4 w-4" />
                        </span>
                        <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Segments</span>
                    </a>
                @endif
                <a href="{{ route('people.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('people.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'People' : ''">
                    <span class="crm-sidebar-icon">
                        <x-lucide-users-round class="h-4 w-4" />
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">People</span>
                </a>
                @can(App\Support\PermissionCatalog::CHURCHES_VIEW)
                <a href="{{ route('churches.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('churches.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Churches' : ''">
                    <span class="crm-sidebar-icon">
                        <x-lucide-church class="h-4 w-4" />
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Churches</span>
                </a>
                @endcan
                <a href="{{ route('activities.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('activities.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Activities' : ''">
                    <span class="crm-sidebar-icon">
                        <x-lucide-calendar-days class="h-4 w-4" />
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Activities</span>
                </a>
                @can(App\Support\PermissionCatalog::EVENTS_VIEW)
                <a href="{{ route('events.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('events.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Events' : ''">
                    <span class="crm-sidebar-icon">
                        <x-lucide-calendar-check class="h-4 w-4" />
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Events</span>
                </a>
                @endcan
                @if ($canAccessCampaigns)
                    <a href="{{ route('campaigns.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('campaigns.*') || request()->routeIs('campaign-members.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Campaigns' : ''">
                        <span class="crm-sidebar-icon"><x-lucide-megaphone class="h-4 w-4" /></span>
                        <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Campaigns</span>
                    </a>
                @endif
                @if ($currentUser?->can(App\Support\PermissionCatalog::BROADCASTS_SEND))
                    <a href="{{ route('broadcasts.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('broadcasts.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Broadcasts' : ''">
                        <span class="crm-sidebar-icon"><x-lucide-send class="h-4 w-4" /></span>
                        <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Broadcasts</span>
                    </a>
                @endif
            </div>
        </div>

        @if ($showAdmin)
            <div class="mt-6">
                <p data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed" class="px-3 text-xs font-semibold uppercase tracking-[0.3em] text-slate-500">Admin</p>
                <div class="mt-2 space-y-1">
                    @if ($canAccessSettings)
                    <a href="{{ route('admin.settings.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('admin.settings.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Settings' : ''">
                        <span class="crm-sidebar-icon">
                            <x-lucide-settings class="h-4 w-4" />
                        </span>
                        <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Settings</span>
                    </a>
                    @endif
                    @can(App\Support\PermissionCatalog::DATA_QUALITY_VIEW)
                    <a href="{{ route('admin.data-quality.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('admin.data-quality.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Data Quality' : ''">
                        <span class="crm-sidebar-icon">
                            <x-lucide-chart-column-increasing class="h-4 w-4" />
                        </span>
                        <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Data Quality</span>
                    </a>
                    @endcan
                    @can(App\Support\PermissionCatalog::IMPORTS_MANAGE)
                    <a href="{{ route('import.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('import.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Import' : ''">
                        <span class="crm-sidebar-icon">
                            <x-lucide-import class="h-4 w-4" />
                        </span>
                        <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Import</span>
                    </a>
                    @endcan
                </div>
            </div>
        @endif
    </aside>

    <div class="border-b border-white/10 bg-slate-900/95 backdrop-blur-xl lg:hidden">
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6">
            <a href="{{ route('dashboard') }}">
                <x-application-logo class="block h-10 w-auto" />
            </a>

            <button @click="open = ! open" class="inline-flex items-center justify-center rounded-md p-2 text-slate-300 transition hover:bg-white/10 hover:text-white focus:outline-none">
                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                    <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div :class="{'block': open, 'hidden': ! open}" class="hidden border-t border-white/10">
            <div class="space-y-1 px-4 py-4">
                <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">{{ __('Dashboard') }}</x-responsive-nav-link>
                @if ($segmentsRoute)
                    <x-responsive-nav-link :href="$segmentsRoute" :active="(request()->routeIs('recruiting.*') && ! request()->routeIs('recruiting.intake.*')) || request()->routeIs('segments.*')">{{ __('Segments') }}</x-responsive-nav-link>
                @endif
                <x-responsive-nav-link :href="route('people.index')" :active="request()->routeIs('people.*')">{{ __('People') }}</x-responsive-nav-link>
                @can(App\Support\PermissionCatalog::CHURCHES_VIEW)
                    <x-responsive-nav-link :href="route('churches.index')" :active="request()->routeIs('churches.*')">{{ __('Churches') }}</x-responsive-nav-link>
                @endcan
                <x-responsive-nav-link :href="route('activities.index')" :active="request()->routeIs('activities.*')">{{ __('Activities') }}</x-responsive-nav-link>
                @can(App\Support\PermissionCatalog::EVENTS_VIEW)
                    <x-responsive-nav-link :href="route('events.index')" :active="request()->routeIs('events.*')">{{ __('Events') }}</x-responsive-nav-link>
                @endcan
                @if ($canAccessCampaigns)
                    <x-responsive-nav-link :href="route('campaigns.index')" :active="request()->routeIs('campaigns.*') || request()->routeIs('campaign-members.*')">{{ __('Campaigns') }}</x-responsive-nav-link>
                @endif
                @if ($currentUser?->can(App\Support\PermissionCatalog::BROADCASTS_SEND))
                    <x-responsive-nav-link :href="route('broadcasts.index')" :active="request()->routeIs('broadcasts.*')">{{ __('Broadcasts') }}</x-responsive-nav-link>
                @endif
                @if ($canAccessSettings)
                    <x-responsive-nav-link :href="route('admin.settings.index')" :active="request()->routeIs('admin.settings.*')">{{ __('Settings') }}</x-responsive-nav-link>
                @endif
                @can(App\Support\PermissionCatalog::DATA_QUALITY_VIEW)
                    <x-responsive-nav-link :href="route('admin.data-quality.index')" :active="request()->routeIs('admin.data-quality.*')">{{ __('Data Quality') }}</x-responsive-nav-link>
                @endcan
                @can(App\Support\PermissionCatalog::IMPORTS_MANAGE)
                    <x-responsive-nav-link :href="route('import.index')" :active="request()->routeIs('import.*')">{{ __('Import') }}</x-responsive-nav-link>
                @endcan
            </div>

            <div class="border-t border-white/10 px-4 py-4">
                <div class="text-base font-medium text-white">{{ Auth::user()->name }}</div>
                <div class="text-sm font-medium text-slate-400">{{ Auth::user()->email }}</div>
                <div class="mt-4 space-y-1">
                    @can(App\Support\PermissionCatalog::USERS_MANAGE)
                        <x-responsive-nav-link :href="route('admin.settings.users.index')" :active="request()->routeIs('admin.settings.users.*')">{{ __('Users') }}</x-responsive-nav-link>
                    @endcan
                    <x-responsive-nav-link :href="route('profile.edit')">{{ __('Profile') }}</x-responsive-nav-link>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-responsive-nav-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">{{ __('Log Out') }}</x-responsive-nav-link>
                    </form>
                </div>
            </div>
        </div>
    </div>
</nav>
