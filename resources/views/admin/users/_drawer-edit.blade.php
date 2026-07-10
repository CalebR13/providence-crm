<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>

<aside class="crm-drawer max-w-2xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">User Settings</p>
                <h3 class="text-xl font-semibold text-slate-950">Edit User</h3>
                <p class="mt-1 text-sm text-slate-500">Update account identity, sending identity, roles, and status.</p>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>
    </div>

    <form id="user-update-{{ $user->id }}" method="POST" action="{{ route('admin.users.update', $user) }}" hx-patch="{{ route('admin.users.update', $user) }}" hx-target="#user-row-{{ $user->id }}" hx-swap="outerHTML" class="space-y-6 p-5">
        @csrf
        @method('PATCH')

        <section class="rounded-2xl border border-slate-200 p-4">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Account</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="user_first_name_{{ $user->id }}" :value="'First name'" />
                    <input id="user_first_name_{{ $user->id }}" name="first_name" value="{{ old('first_name', $user->first_name) }}" class="crm-input" required autofocus autocomplete="given-name">
                </div>
                <div>
                    <x-input-label for="user_last_name_{{ $user->id }}" :value="'Last name'" />
                    <input id="user_last_name_{{ $user->id }}" name="last_name" value="{{ old('last_name', $user->last_name) }}" class="crm-input" required autocomplete="family-name">
                </div>
            </div>

            <div class="mt-4">
                <x-input-label for="user_email_{{ $user->id }}" :value="'Email'" />
                <input id="user_email_{{ $user->id }}" name="email" type="email" value="{{ old('email', $user->email) }}" class="crm-input" required autocomplete="email">
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 p-4">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Email Sender</p>
            <p class="mt-1 text-sm text-slate-500">Leave blank to use {{ config('mail.from.name') }} &lt;{{ config('mail.from.address') }}&gt;.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="user_mail_from_name_{{ $user->id }}" :value="'From name optional'" />
                    <input id="user_mail_from_name_{{ $user->id }}" name="mail_from_name" value="{{ old('mail_from_name', $user->mail_from_name) }}" class="crm-input">
                </div>
                <div>
                    <x-input-label for="user_mail_from_address_{{ $user->id }}" :value="'From email optional'" />
                    <input id="user_mail_from_address_{{ $user->id }}" name="mail_from_address" type="email" value="{{ old('mail_from_address', $user->mail_from_address) }}" class="crm-input">
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 p-4">
            <x-input-label :value="'Roles'" />
            <div class="mt-2 flex flex-wrap gap-3">
                @foreach ($roles as $role)
                    @php($isOwnSystemAdminRole = auth()->user()->is($user) && $role === 'system_admin')
                    <label class="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-2 text-sm font-medium text-slate-700">
                        @if ($isOwnSystemAdminRole)
                            <input type="hidden" name="roles[]" value="{{ $role }}">
                        @endif
                        <input type="checkbox" name="roles[]" value="{{ $role }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 disabled:bg-slate-100" @checked($user->hasRole($role)) @disabled($isOwnSystemAdminRole)>
                        {{ str($role)->headline() }}
                    </label>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 p-4">
            <x-input-label :value="'Segment Access'" />
            <p class="mt-1 text-sm text-slate-500">Controls which profile segments this user can view and edit. System admins can access every segment.</p>
            <div class="mt-3 flex flex-wrap gap-3">
                @foreach ($segmentScopes as $scope => $label)
                    <label @class([
                        'inline-flex items-center gap-2 rounded-full border px-3 py-2 text-sm font-medium',
                        'border-slate-200 text-slate-700' => ! $user->hasRole('system_admin'),
                        'border-slate-200 bg-slate-50 text-slate-400' => $user->hasRole('system_admin'),
                    ])>
                        <input type="checkbox" name="segment_scopes[]" value="{{ $scope }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 disabled:bg-slate-100" @checked($user->hasSegmentScope($scope)) @disabled($user->hasRole('system_admin'))>
                        {{ $label }}
                    </label>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 p-4">
            <label class="flex items-start gap-3 text-sm text-slate-700">
                <input type="checkbox" name="disabled" value="1" class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('disabled', $user->isDisabled())) @disabled(auth()->user()->is($user))>
                <span><span class="font-semibold text-slate-950">Disable this account</span><br>Disabled users cannot sign in. You cannot disable your own account.</span>
            </label>
        </section>

        <div class="flex flex-wrap items-center justify-between gap-3">
            @unless (auth()->user()->is($user))
                <button type="submit" form="user-delete-{{ $user->id }}" class="inline-flex items-center rounded-md border border-red-200 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-red-700 transition hover:bg-red-50">Delete</button>
            @else
                <span></span>
            @endunless

            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="crm-button-secondary" onclick="window.crmDrawers?.closeRecordDrawer()">Cancel</button>
                <button type="submit" class="crm-button-primary">Save User</button>
            </div>
        </div>
    </form>

    @unless (auth()->user()->is($user))
        <form id="user-delete-{{ $user->id }}" method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm('Delete this user account? This cannot be undone.');">
            @csrf
            @method('DELETE')
        </form>
    @endunless
</aside>
