<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Settings</h2>
            <p class="mt-2 text-sm text-slate-300">Manage CRM configuration and administrative tools.</p>
        </div>
    </x-slot>

    <x-admin.settings.layout active="integration-credentials">
        <x-flash-message />

        @if (session('issued_integration_token'))
            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
                <p class="font-semibold text-amber-950">Credential issued</p>
                <p class="mt-1 text-sm text-amber-900">Copy this bearer token now. It will not be shown again.</p>
                <div class="mt-3 flex gap-2">
                    <input
                        readonly
                        value="{{ session('issued_integration_token') }}"
                        class="crm-input min-w-0 flex-1 bg-white font-mono text-sm"
                    >
                    <button
                        type="button"
                        data-copy-text="{{ session('issued_integration_token') }}"
                        class="crm-button-secondary copy-button shrink-0"
                    >
                        Copy
                    </button>
                </div>
            </section>
        @endif

        @if ($errors->any())
            <div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Integration Credentials</p>
                <h3 class="mt-2 text-xl font-semibold text-slate-950">Maverick API access</h3>
                <p class="mt-1 max-w-2xl text-sm text-slate-500">Issue scoped machine credentials for Maverick. Secret tokens are shown only once and are never stored in recoverable form.</p>
            </div>

            <form method="POST" action="{{ route('admin.settings.integration-credentials.store') }}" class="space-y-5 px-6 py-5">
                @csrf

                <div class="max-w-xl">
                    <x-input-label for="name" :value="'Credential name'" />
                    <input id="name" name="name" value="{{ old('name') }}" class="crm-input" placeholder="Maverick production" required>
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>

                <fieldset>
                    <legend class="text-sm font-medium text-slate-700">Scopes</legend>
                    <div class="mt-3 space-y-2">
                        @foreach ($scopes as $scope)
                            <label class="flex items-start gap-3 text-sm text-slate-700">
                                <input type="checkbox" name="scopes[]" value="{{ $scope }}" class="mt-1 rounded border-slate-300 text-sky-600" @checked(in_array($scope, old('scopes', $scopes), true))>
                                <span>{{ $scope }}</span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('scopes')" class="mt-2" />
                    <x-input-error :messages="$errors->get('scopes.*')" class="mt-2" />
                </fieldset>

                <div class="max-w-sm">
                    <x-input-label for="expires_at" :value="'Expires at (optional)'" />
                    <input id="expires_at" name="expires_at" type="datetime-local" value="{{ old('expires_at') }}" class="crm-input">
                    <x-input-error :messages="$errors->get('expires_at')" class="mt-2" />
                </div>

                <button type="submit" class="crm-button-primary">Issue credential</button>
            </form>
        </section>

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <h3 class="text-xl font-semibold text-slate-950">Issued credentials</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-semibold">Name</th>
                            <th class="px-6 py-3 font-semibold">Scopes</th>
                            <th class="px-6 py-3 font-semibold">Status</th>
                            <th class="px-6 py-3 font-semibold">Expires</th>
                            <th class="px-6 py-3 font-semibold">Last used</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($credentials as $credential)
                            <tr>
                                <td class="px-6 py-4">
                                    <div class="font-semibold text-slate-950">{{ $credential->name }}</div>
                                    <div class="mt-1 font-mono text-xs text-slate-500">{{ $credential->public_uuid }}</div>
                                </td>
                                <td class="px-6 py-4 text-slate-600">{{ implode(', ', $credential->scopes ?? []) }}</td>
                                <td class="px-6 py-4">{{ $credential->isActive() ? 'Active' : 'Inactive' }}</td>
                                <td class="px-6 py-4 text-slate-600">{{ $credential->expires_at?->format('M j, Y g:i A') ?? 'Never' }}</td>
                                <td class="px-6 py-4 text-slate-600">{{ $credential->last_used_at?->format('M j, Y g:i A') ?? 'Never' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-8 text-center text-slate-500">No integration credentials issued.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </x-admin.settings.layout>

    <script>
        document.body.addEventListener('click', async (event) => {
            const button = event.target.closest('.copy-button');

            if (!button) {
                return;
            }

            await navigator.clipboard.writeText(button.dataset.copyText);

            const originalText = button.textContent;
            button.textContent = 'Copied';
            setTimeout(() => {
                button.textContent = originalText;
            }, 1500);
        });
    </script>
</x-app-layout>
