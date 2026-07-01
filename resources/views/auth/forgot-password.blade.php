<x-guest-layout>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-white">Reset your password</h1>
        <p class="mt-2 text-sm text-slate-400">Enter your email address and we will send you a password reset link.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <div>
            <x-input-label class="text-slate-200" for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button class="bg-cyan-600 hover:bg-cyan-500 focus:bg-cyan-500 active:bg-cyan-700">
                {{ __('Email Password Reset Link') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
