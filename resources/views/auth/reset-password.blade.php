<x-guest-layout>
    <div class="mb-7">
        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-cyan-200/80">Account recovery</p>
        <h1 class="mt-3 text-3xl font-semibold tracking-tight text-white">Choose a new password</h1>
        <p class="mt-3 text-sm leading-6 text-slate-400">Set a new password to regain access to NW Bridge.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-5">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div>
            <x-input-label class="text-sm font-semibold text-slate-200" for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-2 block h-12 w-full rounded-2xl border-white/10 bg-slate-950/70 px-4 !text-slate-100 shadow-inner shadow-slate-950/20 transition focus:border-cyan-300 focus:ring-cyan-300" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label class="text-sm font-semibold text-slate-200" for="password" :value="__('Password')" />
            <x-text-input id="password" class="mt-2 block h-12 w-full rounded-2xl border-white/10 bg-slate-950/70 px-4 !text-slate-100 shadow-inner shadow-slate-950/20 transition focus:border-cyan-300 focus:ring-cyan-300" type="password" name="password" required autocomplete="new-password" />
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
            <x-primary-button class="rounded-2xl bg-cyan-500 px-6 py-3 text-slate-950 shadow-lg shadow-cyan-950/30 hover:bg-cyan-300 focus:bg-cyan-300 active:bg-cyan-600">
                {{ __('Reset Password') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
