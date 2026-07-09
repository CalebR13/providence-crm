@include('admin.users._row', ['user' => $user, 'roles' => $roles])

<div id="user-invite-link-panel" hx-swap-oob="innerHTML">
    @include('admin.users._invite-link-alert', ['inviteUrl' => $inviteUrl])
</div>

<div id="record-drawer" hx-swap-oob="innerHTML"></div>
