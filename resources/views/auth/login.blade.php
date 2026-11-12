<x-guest-layout>
    <div class="mb-8">
        <h1 class="text-2xl font-semibold tracking-tight text-white">Welcome back</h1>
        <p class="mt-2 text-sm leading-6 text-slate-400">Good to see you. Sign in to keep going.</p>
    </div>

    <x-auth-session-status class="mb-6 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 !text-emerald-200" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label class="!text-sm !font-medium !text-slate-300" for="email" :value="__('Email')" />
            <div class="relative mt-2">
                <x-lucide-mail class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" />
                <input id="email" class="guest-input" type="email" name="email" value="{{ old('email') }}" placeholder="you@nwbbc.com" required autofocus autocomplete="username">
            </div>
            <x-input-error :messages="$errors->get('email')" class="mt-2 !text-rose-300" />
        </div>

        <div x-data="{ show: false }">
            <div class="flex items-center justify-between">
                <x-input-label class="!text-sm !font-medium !text-slate-300" for="password" :value="__('Password')" />
                @if (Route::has('password.request'))
                    <a class="guest-link !text-xs !no-underline hover:!underline" href="{{ route('password.request') }}">
                        {{ __('Forgot password?') }}
                    </a>
                @endif
            </div>
            <div class="relative mt-2">
                <x-lucide-lock class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" />
                <input id="password" class="guest-input !pr-11" :type="show ? 'text' : 'password'" type="password" name="password" required autocomplete="current-password">
                <button type="button" x-cloak x-on:click="show = !show" class="absolute right-1.5 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-slate-500 transition hover:bg-white/5 hover:text-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-cyan-400" x-bind:aria-label="show ? 'Hide password' : 'Show password'" x-bind:aria-pressed="show.toString()">
                    <x-lucide-eye x-show="!show" class="h-4 w-4" />
                    <x-lucide-eye-off x-show="show" class="h-4 w-4" />
                </button>
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2 !text-rose-300" />
        </div>

        <label for="remember_me" class="inline-flex cursor-pointer items-center gap-2.5 select-none">
            <input id="remember_me" type="checkbox" class="h-4 w-4 rounded border-white/15 bg-slate-950 text-cyan-400 transition focus:ring-cyan-400/40 focus:ring-offset-slate-900" name="remember">
            <span class="text-sm text-slate-400">{{ __('Keep me signed in') }}</span>
        </label>

        <button type="submit" class="guest-button w-full">
            {{ __('Sign in') }}
            <x-lucide-arrow-right class="h-4 w-4" />
        </button>
    </form>
</x-guest-layout>
