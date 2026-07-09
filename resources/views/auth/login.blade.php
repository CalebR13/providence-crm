<x-guest-layout>
    <div class="mb-7">
        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-cyan-200/80">Welcome back</p>
        <h1 class="mt-3 text-3xl font-semibold tracking-tight text-white">Sign in to NW Bridge</h1>
        <p class="mt-3 max-w-sm text-sm leading-6 text-slate-400">Access recruiting activity, church relationships, and follow-up in one place.</p>
    </div>

    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label class="text-sm font-semibold text-slate-200" for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-2 block h-12 w-full rounded-2xl border-white/10 bg-slate-950/70 px-4 !text-slate-100 shadow-inner shadow-slate-950/20 transition placeholder:text-slate-500 focus:border-cyan-300 focus:ring-cyan-300" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label class="text-sm font-semibold text-slate-200" for="password" :value="__('Password')" />

            <x-text-input id="password" class="mt-2 block h-12 w-full rounded-2xl border-white/10 bg-slate-950/70 px-4 !text-slate-100 shadow-inner shadow-slate-950/20 transition placeholder:text-slate-500 focus:border-cyan-300 focus:ring-cyan-300"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <label for="remember_me" class="inline-flex items-center gap-3">
                <input id="remember_me" type="checkbox" class="rounded border-white/10 bg-slate-950 text-cyan-500 shadow-sm focus:ring-cyan-500 focus:ring-offset-slate-900" name="remember">
                <span class="text-sm text-slate-400">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="flex flex-col-reverse gap-4 border-t border-white/10 pt-5 sm:flex-row sm:items-center sm:justify-between">
            @if (Route::has('password.request'))
                <a class="rounded-md text-center text-sm font-medium text-slate-400 underline decoration-slate-600 underline-offset-4 transition hover:text-white hover:decoration-cyan-300 focus:outline-none focus:ring-2 focus:ring-cyan-500 focus:ring-offset-2 focus:ring-offset-slate-900 sm:text-left" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="justify-center rounded-2xl bg-cyan-500 px-6 py-3 text-xs text-slate-950 shadow-lg shadow-cyan-950/30 transition hover:bg-cyan-300 focus:bg-cyan-300 active:bg-cyan-600 sm:min-w-28">
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
