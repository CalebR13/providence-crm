<tr id="user-row-{{ $user->id }}">
    <td class="px-6 py-4">
        <p class="font-semibold text-slate-950">{{ $user->name }}</p>
        <p class="mt-1 text-slate-500">{{ $user->email }}</p>
        @if ($user->mail_from_address || $user->mail_from_name)
            <p class="mt-1 text-xs text-slate-400">Sends as {{ $user->mailFromName() }} &lt;{{ $user->mailFromAddress() }}&gt;</p>
        @endif
    </td>
    <td class="px-6 py-4 text-slate-700">
        <p>{{ $user->roles->pluck('name')->reject(fn ($role) => in_array($role, ['user', 'recruiting'], true))->map(fn ($role) => App\Support\PermissionCatalog::role($role)['label'])->join(', ') ?: 'Standard User' }}</p>
        <p class="mt-1 text-xs text-slate-500">
            @if ($user->hasRole('system_admin'))
                All segments: Edit via System Admin
            @else
                @php
                    $levels = collect(App\Models\SegmentScope::options())->map(function ($label, $scope) use ($user) {
                        if ($user->segmentScopes->contains('key', $scope)) {
                            return "$label: Edit";
                        }

                        if ($user->viewSegmentScopes->contains('key', $scope)) {
                            return "$label: View";
                        }

                        return null;
                    })->filter()->join(', ');
                @endphp
                {{ $levels ?: 'No segment access' }}
            @endif
        </p>
        @if (! $user->hasRole('system_admin') && $user->permissions->isNotEmpty())
            <p class="mt-1 text-xs text-slate-400">{{ $user->permissions->count() }} direct {{ str('permission')->plural($user->permissions->count()) }}</p>
        @endif
    </td>
    <td class="px-6 py-4">
        @if ($user->isDisabled())
            <span class="inline-flex rounded-full bg-red-50 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-red-700">Disabled</span>
        @elseif ($user->pendingInvitation)
            <span class="inline-flex rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-amber-700">Pending Setup</span>
        @else
            <span class="inline-flex rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-emerald-700">Active</span>
        @endif
    </td>
    <td class="px-6 py-4">
        <div class="flex flex-wrap justify-end gap-3">
            @if ($user->pendingInvitation)
                <form method="POST" action="{{ route('admin.users.welcome-email.store', $user) }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center rounded-md border border-sky-200 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-sky-700 transition hover:bg-sky-50">Resend Welcome</button>
                </form>
            @endif

            <button type="button" hx-get="{{ route('admin.users.drawer.edit', $user) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="inline-flex items-center rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-slate-700 transition hover:bg-slate-50">Edit</button>
        </div>
    </td>
</tr>
