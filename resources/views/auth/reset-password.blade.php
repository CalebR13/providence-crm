<x-guest-layout>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-white">Choose a new password</h1>
        <p class="mt-2 text-sm text-slate-400">Set a new password to regain access to NW Connect.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div>
            <x-input-label class="text-slate-200" for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label class="text-slate-200" for="password" :value="__('Password')" />
            <x-text-input id="password" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label class="text-slate-200" for="password_confirmation" :value="__('Confirm Password')" />

            <x-text-input id="password_confirmation" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100"
                                type="password"
                                name="password_confirmation" required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button class="bg-cyan-600 hover:bg-cyan-500 focus:bg-cyan-500 active:bg-cyan-700">
                {{ __('Reset Password') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
