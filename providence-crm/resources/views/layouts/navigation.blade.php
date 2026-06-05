<nav x-data="{ open: false }" class="relative z-50 border-b border-white/10 bg-slate-950/70 backdrop-blur-xl">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}">
                        <x-application-logo class="block h-10 w-auto" />
                    </a>
                </div>

                <div class="hidden space-x-8 sm:-my-px sm:ms-10 sm:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" class="border-sky-400 text-slate-100 hover:text-sky-200 focus:border-sky-400 focus:text-sky-200">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    <x-nav-link :href="route('churches.index')" :active="request()->routeIs('churches.*')" class="border-sky-400 text-slate-100 hover:text-sky-200 focus:border-sky-400 focus:text-sky-200">
                        {{ __('Churches') }}
                    </x-nav-link>
                    <x-nav-link :href="route('people.index')" :active="request()->routeIs('people.*')" class="border-sky-400 text-slate-100 hover:text-sky-200 focus:border-sky-400 focus:text-sky-200">
                        {{ __('People') }}
                    </x-nav-link>
                    <x-nav-link :href="route('recruiting-activities.index')" :active="request()->routeIs('recruiting-activities.*')" class="border-sky-400 text-slate-100 hover:text-sky-200 focus:border-sky-400 focus:text-sky-200">
                        {{ __('Activities') }}
                    </x-nav-link>
                    <x-nav-link :href="route('import.index')" :active="request()->routeIs('import.*')" class="border-sky-400 text-slate-100 hover:text-sky-200 focus:border-sky-400 focus:text-sky-200">
                        {{ __('Import') }}
                    </x-nav-link>
                </div>
            </div>

            <div class="hidden sm:flex sm:items-center sm:ms-6">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center rounded-full border border-white/10 bg-white/5 px-4 py-2 text-sm font-medium leading-4 text-slate-200 transition hover:bg-white/10 hover:text-white focus:outline-none">
                            <div>{{ Auth::user()->name }}</div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center rounded-md p-2 text-slate-300 transition hover:bg-white/10 hover:text-white focus:outline-none">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('churches.index')" :active="request()->routeIs('churches.*')">
                {{ __('Churches') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('people.index')" :active="request()->routeIs('people.*')">
                {{ __('People') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('recruiting-activities.index')" :active="request()->routeIs('recruiting-activities.*')">
                {{ __('Activities') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('import.index')" :active="request()->routeIs('import.*')">
                {{ __('Import') }}
            </x-responsive-nav-link>
        </div>

        <div class="pt-4 pb-1 border-t border-white/10">
            <div class="px-4">
                <div class="font-medium text-base text-white">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-slate-400">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
