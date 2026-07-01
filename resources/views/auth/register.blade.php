<x-guest-layout>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-white">Create a NW Connect account</h1>
        <p class="mt-2 text-sm text-slate-400">Set up a recruiting team login to manage churches, people, and pipeline activity.</p>
    </div>

    <form method="POST" action="{{ route('register') }}">
        @csrf

        <div>
            <x-input-label class="text-slate-200" for="name" :value="__('Name')" />
            <x-text-input id="name" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label class="text-slate-200" for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label class="text-slate-200" for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100"
                            type="password"
                            name="password"
                            required autocomplete="new-password" />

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
            <a class="rounded-md text-sm text-slate-400 underline hover:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500 focus:ring-offset-2 focus:ring-offset-slate-900" href="{{ route('login') }}">
                {{ __('Already registered?') }}
            </a>

            <x-primary-button class="ms-4 bg-cyan-600 hover:bg-cyan-500 focus:bg-cyan-500 active:bg-cyan-700">
                {{ __('Register') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
