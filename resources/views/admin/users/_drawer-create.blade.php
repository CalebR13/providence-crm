<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>

<aside class="crm-drawer max-w-2xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">User Onboarding</p>
                <h3 class="text-xl font-semibold text-slate-950">Add User</h3>
                <p class="mt-1 text-sm text-slate-500">Create the account now, then optionally send the setup email.</p>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.users.invitations.store') }}" hx-post="{{ route('admin.users.invitations.store') }}" hx-target="#user-settings-rows" hx-swap="beforeend" hx-on::after-request="if (event.detail.successful) window.crmDrawers?.closeRecordDrawer()" class="space-y-6 p-5">
        @csrf

        <section class="rounded-2xl border border-slate-200 p-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="user_first_name_new" :value="'First name'" />
                    <input id="user_first_name_new" name="first_name" value="{{ old('first_name') }}" class="crm-input" required autofocus autocomplete="given-name">
                </div>
                <div>
                    <x-input-label for="user_last_name_new" :value="'Last name'" />
                    <input id="user_last_name_new" name="last_name" value="{{ old('last_name') }}" class="crm-input" required autocomplete="family-name">
                </div>
            </div>

            <div class="mt-4">
                <x-input-label for="user_email_new" :value="'Email'" />
                <input id="user_email_new" name="email" type="email" value="{{ old('email') }}" class="crm-input" required autocomplete="email">
            </div>

            <div class="mt-4">
                <x-input-label :value="'Roles'" />
                <div class="mt-2 flex flex-wrap gap-3">
                    @foreach ($roles as $role)
                        <label class="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" name="roles[]" value="{{ $role }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(in_array($role, old('roles', []), true))>
                            {{ str($role)->headline() }}
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="mt-4 rounded-2xl border border-slate-200 p-4">
                <x-input-label :value="'Segment Access'" />
                <p class="mt-1 text-xs text-slate-500">Controls which profile segments this user can view and edit. System admins can access every segment.</p>
                <div class="mt-3 flex flex-wrap gap-3">
                    @foreach ($segmentScopes as $scope => $label)
                        <label class="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" name="segment_scopes[]" value="{{ $scope }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(in_array($scope, old('segment_scopes', []), true))>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>

            <label class="mt-5 flex items-start gap-3 rounded-2xl border border-sky-100 bg-sky-50 px-4 py-3 text-sm text-slate-700">
                <input type="checkbox" name="send_welcome_email" value="1" class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('send_welcome_email', true))>
                <span><span class="font-semibold text-slate-950">Send welcome email</span><br>The email includes the 90-day setup link.</span>
            </label>
        </section>

        <div class="flex flex-wrap justify-end gap-3">
            <button type="button" class="crm-button-secondary" onclick="window.crmDrawers?.closeRecordDrawer()">Cancel</button>
            <button type="submit" class="crm-button-primary">Add User</button>
        </div>
    </form>
</aside>
