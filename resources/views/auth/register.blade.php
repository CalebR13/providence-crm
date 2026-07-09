<x-guest-layout>
    <div class="mb-7">
        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-cyan-200/80">Team access</p>
        <h1 class="mt-3 text-3xl font-semibold tracking-tight text-white">Create a NW Bridge account</h1>
        <p class="mt-3 text-sm leading-6 text-slate-400">Set up a recruiting team login to manage people, churches, and follow-up.</p>
    </div>

    <form method="POST" action="{{ route('register') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label class="text-sm font-semibold text-slate-200" for="name" :value="__('Name')" />
            <x-text-input id="name" class="mt-2 block h-12 w-full rounded-2xl border-white/10 bg-slate-950/70 px-4 !text-slate-100 shadow-inner shadow-slate-950/20 transition focus:border-cyan-300 focus:ring-cyan-300" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div>
            <x-input-label class="text-sm font-semibold text-slate-200" for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-2 block h-12 w-full rounded-2xl border-white/10 bg-slate-950/70 px-4 !text-slate-100 shadow-inner shadow-slate-950/20 transition focus:border-cyan-300 focus:ring-cyan-300" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label class="text-sm font-semibold text-slate-200" for="password" :value="__('Password')" />

            <x-text-input id="password" class="mt-2 block h-12 w-full rounded-2xl border-white/10 bg-slate-950/70 px-4 !text-slate-100 shadow-inner shadow-slate-950/20 transition focus:border-cyan-300 focus:ring-cyan-300"
                            type="password"
                            name="password"
                            required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label class="text-sm font-semibold text-slate-200" for="password_confirmation" :value="__('Confirm Password')" />

            <x-text-input id="password_confirmation" class="mt-2 block h-12 w-full rounded-2xl border-white/10 bg-slate-950/70 px-4 !text-slate-100 shadow-inner shadow-slate-950/20 transition focus:border-cyan-300 focus:ring-cyan-300"
                            type="password"
                            name="password_confirmation" required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end border-t border-white/10 pt-5">
            <a class="rounded-md text-sm text-slate-400 underline hover:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500 focus:ring-offset-2 focus:ring-offset-slate-900" href="{{ route('login') }}">
                {{ __('Already registered?') }}
            </a>

            <x-primary-button class="ms-4 rounded-2xl bg-cyan-500 px-6 py-3 text-slate-950 shadow-lg shadow-cyan-950/30 hover:bg-cyan-300 focus:bg-cyan-300 active:bg-cyan-600">
                {{ __('Register') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
