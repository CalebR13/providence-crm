<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Settings</h2>
            <p class="mt-2 text-sm text-slate-300">Manage CRM configuration and administrative tools.</p>
        </div>
    </x-slot>

    <x-admin.settings.layout active="users">
        <div id="user-invite-link-panel">
            @if (session('invite_url'))
                @include('admin.users._invite-link-alert', ['inviteUrl' => session('invite_url')])
            @endif
        </div>

        <x-flash-message />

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
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Users</p>
                        <h3 class="mt-2 text-xl font-semibold text-slate-950">Accounts</h3>
                        <p class="mt-1 max-w-2xl text-sm text-slate-500">New users are available immediately for assignments. Pending setup means they still need to set a password.</p>
                    </div>
                    <button type="button" hx-get="{{ route('admin.users.drawer.create') }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary justify-center gap-2">
                        <x-lucide-user-plus class="h-4 w-4" />
                        <span>Add User</span>
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">User</th>
                            <th class="px-6 py-3">Access</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="user-settings-rows" class="divide-y divide-slate-100 bg-white">
                        @forelse ($users as $user)
                            @include('admin.users._row', ['user' => $user, 'roles' => $roles])
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-8 text-center text-slate-500">No users yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Pending</p>
                <h3 class="mt-2 text-xl font-semibold text-slate-950">Setup links</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Invitee</th>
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
                                <td colspan="4" class="px-6 py-8 text-center text-slate-500">No pending setup links.</td>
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
