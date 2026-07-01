<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">User Management</h2>
            <p class="mt-2 text-sm text-slate-300">Invite users and manage CRM access roles.</p>
        </div>
    </x-slot>

    <div class="crm-shell space-y-6">
        @if (session('invite_url'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-emerald-950">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-emerald-700">Invitation Created</p>
                <p class="mt-2 text-sm">Share this link with the invited user. It will not be shown again.</p>
                <input readonly value="{{ session('invite_url') }}" class="mt-3 w-full rounded-xl border border-emerald-200 bg-white px-3 py-2 text-sm text-slate-900">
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
                <x-primary-button class="justify-center bg-sky-600 hover:bg-sky-500">Generate Link</x-primary-button>
            </form>
        </section>

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Users</p>
                <h3 class="mt-2 text-xl font-semibold text-slate-950">Active accounts</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">User</th>
                            <th class="px-6 py-3">Roles</th>
                            <th class="px-6 py-3 text-right">Update</th>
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
                                        @foreach ($roles as $role)
                                            <label class="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-2 font-medium text-slate-700">
                                                <input type="checkbox" name="roles[]" value="{{ $role }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked($user->hasRole($role))>
                                                {{ str($role)->headline() }}
                                            </label>
                                        @endforeach
                                    </form>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <x-primary-button form="roles-{{ $user->id }}" class="bg-sky-600 hover:bg-sky-500">Save</x-primary-button>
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
                                <td class="px-6 py-4 text-slate-700">{{ collect($invitation->roles)->map(fn ($role) => str($role)->headline())->join(', ') }}</td>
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
                                <td colspan="4" class="px-6 py-8 text-center text-slate-500">No pending invitations.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
