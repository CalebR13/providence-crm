<nav x-data="{ open: false }" class="relative z-50">
    <aside
        data-crm-sidebar
        class="fixed inset-y-0 left-0 hidden flex-col border-r border-white/10 bg-slate-900/95 py-4 shadow-2xl shadow-slate-950/20 backdrop-blur-xl lg:flex {{ $crmSidebarInitiallyCollapsed ? 'w-16 px-2' : 'w-56 px-3' }}"
        :class="$store.shell.sidebarCollapsed ? '!w-16 !px-2' : '!w-56 !px-3'"
    >
        <div class="flex items-center justify-between gap-2" :class="$store.shell.sidebarCollapsed ? 'justify-center' : 'justify-between'">
            <a href="{{ route('dashboard') }}" class="min-w-0">
                <div data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">
                    <div class="flex min-w-0 items-center gap-2.5 text-white">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-300 via-sky-400 to-indigo-500 text-[12px] font-black tracking-tight text-slate-950 shadow-lg shadow-cyan-950/20 ring-1 ring-white/20">
                            NW
                        </div>
                        <div class="min-w-0">
                            <div class="truncate text-base font-semibold leading-tight tracking-tight text-white">NW Connect</div>
                            <div class="truncate text-[10px] font-semibold uppercase tracking-[0.18em] text-cyan-100/65">People + Churches</div>
                        </div>
                    </div>
                </div>
                <div data-crm-sidebar-collapsed="flex" x-show="$store.shell.sidebarCollapsed" class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-300 via-sky-400 to-indigo-500 text-[12px] font-black tracking-tight text-slate-950 shadow-lg shadow-cyan-950/20 ring-1 ring-white/20" style="display: none;">
                    NW
                </div>
            </a>

            <button
                type="button"
                @click="$store.shell.toggleSidebar()"
                class="hidden h-9 w-9 items-center justify-center rounded-xl border border-white/10 bg-white/5 text-slate-300 transition hover:bg-white/10 hover:text-white lg:inline-flex"
                :class="$store.shell.sidebarCollapsed ? 'absolute -right-4 top-4' : ''"
                :title="$store.shell.sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
            >
                <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" :class="$store.shell.sidebarCollapsed ? 'rotate-180' : ''">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 19-7-7 7-7" />
                </svg>
            </button>
        </div>

        <div class="mt-6">
            <p data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed" class="px-3 text-xs font-semibold uppercase tracking-[0.3em] text-slate-500">Workspace</p>
            <div class="mt-2 space-y-1">
                <a href="{{ route('dashboard') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('dashboard') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Dashboard' : ''">
                    <span class="crm-sidebar-icon">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 13.5h6v7H3zm12-10h6v17h-6zM9 8h6v12H9z" />
                        </svg>
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Dashboard</span>
                </a>
                <a href="{{ route('recruiting.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('recruiting.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Recruiting' : ''">
                    <span class="crm-sidebar-icon">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19V5m0 14 4-4m-4 4-4-4m16 4V9m0 10 4-4m-4 4-4-4M9 9h6" />
                        </svg>
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Recruiting</span>
                </a>
                <a href="{{ route('people.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('people.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'People' : ''">
                    <span class="crm-sidebar-icon">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 19a6 6 0 0 0-12 0m15-9a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM9 10a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm11 9a5 5 0 0 0-5-5h-1" />
                        </svg>
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">People</span>
                </a>
                <a href="{{ route('churches.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('churches.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Churches' : ''">
                    <span class="crm-sidebar-icon">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3 4 7v2h16V7l-8-4Zm-6 8h12v8H6zm3 0V8m6 3V8M4 19h16" />
                        </svg>
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Churches</span>
                </a>
                <a href="{{ route('recruiting-activities.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('recruiting-activities.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Activities' : ''">
                    <span class="crm-sidebar-icon">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3M4 11h16M6 5h12a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z" />
                        </svg>
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Activities</span>
                </a>
            </div>
        </div>

        @role('system_admin')
            <div class="mt-6">
                <p data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed" class="px-3 text-xs font-semibold uppercase tracking-[0.3em] text-slate-500">Admin</p>
                <div class="mt-2 space-y-1">
                    <a href="{{ route('admin.users.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('admin.users.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Users' : ''">
                        <span class="crm-sidebar-icon">
                            <x-lucide-users class="h-4 w-4" />
                        </span>
                        <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Users</span>
                    </a>
                <a href="{{ route('import.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('import.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Import' : ''">
                    <span class="crm-sidebar-icon">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16V4m0 12 4-4m-4 4-4-4M4 18v1a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1" />
                        </svg>
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Import</span>
                </a>
                <a href="{{ route('admin.data-quality.index') }}" data-crm-sidebar-link class="crm-sidebar-link {{ request()->routeIs('admin.data-quality.*') ? 'crm-sidebar-link-active' : '' }}" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Data Quality' : ''">
                    <span class="crm-sidebar-icon">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 17v-5m3 5V7m3 10v-3M5 21h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2Z" />
                        </svg>
                    </span>
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Data Quality</span>
                </a>
                </div>
            </div>
        @endrole

        <div data-crm-sidebar-account class="mt-auto rounded-xl border border-white/10 bg-gradient-to-br from-white/[0.07] to-white/[0.02] p-3 shadow-2xl shadow-slate-950/20" :class="$store.shell.sidebarCollapsed ? '!px-1.5 !py-2' : '!p-3'">
            <p class="text-xs font-semibold uppercase tracking-[0.25em] text-slate-500">Signed In</p>
            <p data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed" class="mt-3 text-sm font-semibold text-white">{{ Auth::user()->name }}</p>
            <p data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed" class="mt-1 text-sm text-slate-400">{{ Auth::user()->email }}</p>
            <div data-crm-sidebar-actions class="mt-3 flex gap-2" :class="$store.shell.sidebarCollapsed ? 'flex-col' : 'flex-row'">
                <a href="{{ route('profile.edit') }}" data-crm-sidebar-account-button class="crm-button-secondary border-white/10 bg-white/5 px-3 py-2 text-white hover:bg-white/10" :class="$store.shell.sidebarCollapsed ? '!justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Profile' : ''">
                    <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Profile</span>
                    <svg data-crm-sidebar-collapsed="block" x-show="$store.shell.sidebarCollapsed" class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="display: none;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15.75 6.75a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.118a7.5 7.5 0 0 1 15 0A17.933 17.933 0 0 1 12 21.75a17.933 17.933 0 0 1-7.5-1.632Z" />
                    </svg>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" data-crm-sidebar-account-button class="crm-button-secondary border-white/10 bg-white/5 px-3 py-2 text-white hover:bg-white/10" :class="$store.shell.sidebarCollapsed ? '!w-full !justify-center !px-0' : ''" :title="$store.shell.sidebarCollapsed ? 'Log Out' : ''">
                        <span data-crm-sidebar-expanded x-show="!$store.shell.sidebarCollapsed">Log Out</span>
                        <svg data-crm-sidebar-collapsed="block" x-show="$store.shell.sidebarCollapsed" class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="display: none;">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6A2.25 2.25 0 0 0 5.25 5.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m-3 0 3-3m0 0 3 3m-3-3H9" />
                        </svg>
                    </button>
                </form>
            </div>
        </div>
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
                <x-responsive-nav-link :href="route('recruiting.index')" :active="request()->routeIs('recruiting.*')">{{ __('Recruiting') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('people.index')" :active="request()->routeIs('people.*')">{{ __('People') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('churches.index')" :active="request()->routeIs('churches.*')">{{ __('Churches') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('recruiting-activities.index')" :active="request()->routeIs('recruiting-activities.*')">{{ __('Activities') }}</x-responsive-nav-link>
                @role('system_admin')
                    <x-responsive-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')">{{ __('Users') }}</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('import.index')" :active="request()->routeIs('import.*')">{{ __('Import') }}</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('admin.data-quality.index')" :active="request()->routeIs('admin.data-quality.*')">{{ __('Data Quality') }}</x-responsive-nav-link>
                @endrole
            </div>

            <div class="border-t border-white/10 px-4 py-4">
                <div class="text-base font-medium text-white">{{ Auth::user()->name }}</div>
                <div class="text-sm font-medium text-slate-400">{{ Auth::user()->email }}</div>
                <div class="mt-4 space-y-1">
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
