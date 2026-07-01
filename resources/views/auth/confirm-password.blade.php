<x-guest-layout>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-white">Confirm your password</h1>
        <p class="mt-2 text-sm text-slate-400">This is a secure area of the application. Please confirm your password before continuing.</p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <div>
            <x-input-label class="text-slate-200" for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex justify-end mt-4">
            <x-primary-button class="bg-cyan-600 hover:bg-cyan-500 focus:bg-cyan-500 active:bg-cyan-700">
                {{ __('Confirm') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
