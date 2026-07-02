<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Settings</h2>
            <p class="mt-2 text-sm text-slate-300">Manage CRM configuration and administrative tools.</p>
        </div>
    </x-slot>

    <x-admin.settings.layout active="users">
        @if (session('invite_url'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-emerald-950">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-emerald-700">Invitation Created</p>
                <p class="mt-2 text-sm">Share this link with the invited user. It is also available while the invitation is open.</p>
                <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                    <input readonly value="{{ session('invite_url') }}" class="copy-target w-full rounded-xl border border-emerald-200 bg-white px-3 py-2 text-sm text-slate-900">
                    <button type="button" data-copy-text="{{ session('invite_url') }}" class="copy-button rounded-xl border border-emerald-300 bg-white px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">Copy</button>
                </div>
            </div>
        @endif

        @if (session('status'))
            <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm font-medium text-sky-900">{{ session('status') }}</div>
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

        <section class="crm-panel p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Invite</p>
                    <h3 class="mt-2 text-xl font-semibold text-slate-950">Create an invite link</h3>
                </div>
                <x-lucide-user-plus class="h-6 w-6 text-sky-600" />
            </div>

            <form method="POST" action="{{ route('admin.users.invitations.store') }}" class="mt-6 grid gap-4 lg:grid-cols-[1fr_1fr_1.4fr_auto] lg:items-end">
                @csrf
                <div>
                    <x-input-label for="name" :value="'Name optional'" />
                    <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name')" />
                </div>
                <div>
                    <x-input-label for="email" :value="'Email'" />
                    <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email')" required />
                </div>
                <div>
                    <x-input-label :value="'Roles'" />
                    <div class="mt-2 flex flex-wrap gap-3">
                        @foreach ($roles as $role)
                            <label class="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-2 text-sm font-medium text-slate-700">
                                <input type="checkbox" name="roles[]" value="{{ $role }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(in_array($role, old('roles', ['user']), true))>
                                {{ str($role)->headline() }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <x-primary-button class="justify-center bg-cyan-700 hover:bg-cyan-600">Generate Link</x-primary-button>
            </form>
        </section>

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Users</p>
                <h3 class="mt-2 text-xl font-semibold text-slate-950">Accounts</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">User</th>
                            <th class="px-6 py-3">Roles</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($users as $user)
                            <tr>
                                <td class="px-6 py-4">
                                    <p class="font-semibold text-slate-950">{{ $user->name }}</p>
                                    <p class="mt-1 text-slate-500">{{ $user->email }}</p>
                                </td>
                                <td class="px-6 py-4">
                                    <form id="roles-{{ $user->id }}" method="POST" action="{{ route('admin.users.roles.update', $user) }}" class="flex flex-wrap gap-3">
                                        @csrf
                                        @method('PATCH')
                                        @forelse ($roles as $role)
                                            @php($isOwnSystemAdminRole = auth()->user()->is($user) && $role === 'system_admin')
                                            <label class="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-2 font-medium text-slate-700">
                                                @if ($isOwnSystemAdminRole)
                                                    <input type="hidden" name="roles[]" value="{{ $role }}">
                                                @endif
                                                <input type="checkbox" name="roles[]" value="{{ $role }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 disabled:bg-slate-100" @checked($user->hasRole($role)) @disabled($isOwnSystemAdminRole)>
                                                {{ str($role)->headline() }}
                                            </label>
                                        @empty
                                            <span class="text-slate-500">Standard CRM access</span>
                                        @endforelse
                                    </form>
                                </td>
                                <td class="px-6 py-4">
                                    @if ($user->isDisabled())
                                        <span class="inline-flex rounded-full bg-red-50 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-red-700">Disabled</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-emerald-700">Active</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-wrap justify-end gap-3">
                                        <x-primary-button form="roles-{{ $user->id }}" class="bg-cyan-700 hover:bg-cyan-600">Save</x-primary-button>

                                        @unless (auth()->user()->is($user))
                                            <form method="POST" action="{{ route('admin.users.status.update', $user) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="disabled" value="{{ $user->isDisabled() ? 0 : 1 }}">
                                                <button type="submit" class="inline-flex items-center rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-slate-700 transition hover:bg-slate-50">
                                                    {{ $user->isDisabled() ? 'Enable' : 'Disable' }}
                                                </button>
                                            </form>

                                            <form method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm('Delete this user account? This cannot be undone.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex items-center rounded-md border border-red-200 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-red-700 transition hover:bg-red-50">Delete</button>
                                            </form>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Pending</p>
                <h3 class="mt-2 text-xl font-semibold text-slate-950">Open invitations</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Invitee</th>
                            <th class="px-6 py-3">Roles</th>
                            <th class="px-6 py-3">Link</th>
                            <th class="px-6 py-3">Expires</th>
                            <th class="px-6 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($pendingInvitations as $invitation)
                            <tr>
                                <td class="px-6 py-4">
                                    <p class="font-semibold text-slate-950">{{ $invitation->name ?: 'Pending user' }}</p>
                                    <p class="mt-1 text-slate-500">{{ $invitation->email }}</p>
                                    <p class="mt-1 text-xs text-slate-400">Invited by {{ $invitation->invitedBy?->name }}</p>
                                </td>
                                <td class="px-6 py-4 text-slate-700">
                                    {{ collect($invitation->roles)->reject(fn ($role) => $role === 'user')->map(fn ($role) => str($role)->headline())->join(', ') ?: 'Standard CRM access' }}
                                </td>
                                <td class="px-6 py-4">
                                    @php($inviteUrl = route('invitations.accept', $invitation->token))
                                    <div class="flex min-w-80 max-w-xl gap-2">
                                        <input readonly value="{{ $inviteUrl }}" class="copy-target w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700">
                                        <button type="button" data-copy-text="{{ $inviteUrl }}" class="copy-button rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Copy</button>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-slate-700">{{ $invitation->expires_at?->toFormattedDateString() }}</td>
                                <td class="px-6 py-4 text-right">
                                    <form method="POST" action="{{ route('admin.users.invitations.destroy', $invitation) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="font-semibold text-red-600 hover:text-red-700">Revoke</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-8 text-center text-slate-500">No pending invitations.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </x-admin.settings.layout>

    <script>
        document.querySelectorAll('.copy-button').forEach((button) => {
            button.addEventListener('click', async () => {
                await navigator.clipboard.writeText(button.dataset.copyText);

                const originalText = button.textContent;

                button.textContent = 'Copied';
                setTimeout(() => {
                    button.textContent = originalText;
                }, 1500);
            });
        });
    </script>
</x-app-layout>
