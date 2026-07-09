<x-guest-layout>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-white">Accept your invitation</h1>
        <p class="mt-2 text-sm text-slate-400">Create your NW Connect account for {{ $invitation->email }}.</p>
    </div>

    <form method="POST" action="{{ route('invitations.store', $token) }}">
        @csrf

        @if ($invitation->user_id === null)
            <div>
                <x-input-label class="text-slate-200" for="name" :value="__('Name')" />
                <x-text-input id="name" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100" type="text" name="name" :value="old('name', $invitation->name)" required autofocus autocomplete="name" />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>
        @endif

        <div @class(['mt-4' => $invitation->user_id === null])>
            <x-input-label class="text-slate-200" for="password" :value="__('Password')" />
            <x-text-input id="password" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100" type="password" name="password" required autocomplete="new-password" :autofocus="$invitation->user_id !== null" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label class="text-slate-200" for="password_confirmation" :value="__('Confirm Password')" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full border-white/10 bg-slate-950/60 !text-slate-100" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="mt-6 flex items-center justify-end">
            <x-primary-button class="bg-cyan-600 hover:bg-cyan-500 focus:bg-cyan-500 active:bg-cyan-700">
                {{ __('Create Account') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
