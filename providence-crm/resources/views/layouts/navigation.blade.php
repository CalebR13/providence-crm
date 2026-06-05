<nav x-data="{ open: false }" class="relative z-50">
    <aside class="fixed inset-y-0 left-0 hidden w-72 flex-col border-r border-white/10 bg-slate-950/95 px-5 py-6 backdrop-blur-xl lg:flex">
        <div class="flex items-center">
            <a href="{{ route('dashboard') }}">
                <x-application-logo class="block h-10 w-auto" />
            </a>
        </div>

        <div class="mt-8">
            <p class="px-3 text-xs font-semibold uppercase tracking-[0.3em] text-slate-500">Workspace</p>
            <div class="mt-3 space-y-1.5">
                <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'bg-sky-500/15 text-white ring-1 ring-sky-400/30' : 'text-slate-300 hover:bg-white/5 hover:text-white' }} flex items-center gap-3 rounded-2xl px-3 py-3 text-sm font-medium transition">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/5 text-xs font-semibold">DB</span>
                    <span>Dashboard</span>
                </a>
                <a href="{{ route('recruiting.index') }}" class="{{ request()->routeIs('recruiting.*') ? 'bg-sky-500/15 text-white ring-1 ring-sky-400/30' : 'text-slate-300 hover:bg-white/5 hover:text-white' }} flex items-center gap-3 rounded-2xl px-3 py-3 text-sm font-medium transition">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/5 text-xs font-semibold">RC</span>
                    <span>Recruiting Central</span>
                </a>
                <a href="{{ route('people.index') }}" class="{{ request()->routeIs('people.*') ? 'bg-sky-500/15 text-white ring-1 ring-sky-400/30' : 'text-slate-300 hover:bg-white/5 hover:text-white' }} flex items-center gap-3 rounded-2xl px-3 py-3 text-sm font-medium transition">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/5 text-xs font-semibold">PE</span>
                    <span>People</span>
                </a>
                <a href="{{ route('churches.index') }}" class="{{ request()->routeIs('churches.*') ? 'bg-sky-500/15 text-white ring-1 ring-sky-400/30' : 'text-slate-300 hover:bg-white/5 hover:text-white' }} flex items-center gap-3 rounded-2xl px-3 py-3 text-sm font-medium transition">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/5 text-xs font-semibold">CH</span>
                    <span>Churches</span>
                </a>
                <a href="{{ route('recruiting-activities.index') }}" class="{{ request()->routeIs('recruiting-activities.*') ? 'bg-sky-500/15 text-white ring-1 ring-sky-400/30' : 'text-slate-300 hover:bg-white/5 hover:text-white' }} flex items-center gap-3 rounded-2xl px-3 py-3 text-sm font-medium transition">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/5 text-xs font-semibold">AC</span>
                    <span>Activities</span>
                </a>
            </div>
        </div>

        <div class="mt-8">
            <p class="px-3 text-xs font-semibold uppercase tracking-[0.3em] text-slate-500">Admin</p>
            <div class="mt-3 space-y-1.5">
                <a href="{{ route('import.index') }}" class="{{ request()->routeIs('import.*') ? 'bg-sky-500/15 text-white ring-1 ring-sky-400/30' : 'text-slate-300 hover:bg-white/5 hover:text-white' }} flex items-center gap-3 rounded-2xl px-3 py-3 text-sm font-medium transition">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/5 text-xs font-semibold">IM</span>
                    <span>Import</span>
                </a>
                <a href="{{ route('admin.data-quality.index') }}" class="{{ request()->routeIs('admin.data-quality.*') ? 'bg-sky-500/15 text-white ring-1 ring-sky-400/30' : 'text-slate-300 hover:bg-white/5 hover:text-white' }} flex items-center gap-3 rounded-2xl px-3 py-3 text-sm font-medium transition">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/5 text-xs font-semibold">DQ</span>
                    <span>Data Quality</span>
                </a>
            </div>
        </div>

        <div class="mt-auto rounded-3xl border border-white/10 bg-white/5 p-4">
            <p class="text-xs font-semibold uppercase tracking-[0.25em] text-slate-500">Signed In</p>
            <p class="mt-3 text-sm font-semibold text-white">{{ Auth::user()->name }}</p>
            <p class="mt-1 text-sm text-slate-400">{{ Auth::user()->email }}</p>
            <div class="mt-4 flex gap-2">
                <a href="{{ route('profile.edit') }}" class="crm-button-secondary border-white/10 bg-white/5 px-3 py-2 text-white hover:bg-white/10">Profile</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="crm-button-secondary border-white/10 bg-white/5 px-3 py-2 text-white hover:bg-white/10">Log Out</button>
                </form>
            </div>
        </div>
    </aside>

    <div class="border-b border-white/10 bg-slate-950/80 backdrop-blur-xl lg:hidden">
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
                <x-responsive-nav-link :href="route('recruiting.index')" :active="request()->routeIs('recruiting.*')">{{ __('Recruiting Central') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('people.index')" :active="request()->routeIs('people.*')">{{ __('People') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('churches.index')" :active="request()->routeIs('churches.*')">{{ __('Churches') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('recruiting-activities.index')" :active="request()->routeIs('recruiting-activities.*')">{{ __('Activities') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('import.index')" :active="request()->routeIs('import.*')">{{ __('Import') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('admin.data-quality.index')" :active="request()->routeIs('admin.data-quality.*')">{{ __('Data Quality') }}</x-responsive-nav-link>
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
