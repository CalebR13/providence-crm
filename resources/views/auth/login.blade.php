<x-guest-layout>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-white">Sign in to Providence CRM</h1>
        <p class="mt-2 text-sm text-slate-400">Access recruiting activity, church relationships, and prospect pipeline data.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <div>
            <x-input-label class="text-slate-200" for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full border-white/10 bg-slate-950/60 text-slate-100" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label class="text-slate-200" for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full border-white/10 bg-slate-950/60 text-slate-100"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="block mt-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-white/10 bg-slate-950 text-sky-500 shadow-sm focus:ring-sky-500" name="remember">
                <span class="ms-2 text-sm text-slate-400">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="flex items-center justify-end mt-4">
            @if (Route::has('register'))
                <a class="rounded-md text-sm text-slate-400 underline hover:text-white focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-2 focus:ring-offset-slate-900" href="{{ route('register') }}">
                    {{ __('Register') }}
                </a>
            @endif

            @if (Route::has('password.request'))
                <a class="ms-4 rounded-md text-sm text-slate-400 underline hover:text-white focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-2 focus:ring-offset-slate-900" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="ms-3 bg-sky-500 hover:bg-sky-400 focus:bg-sky-400 active:bg-sky-600">
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
