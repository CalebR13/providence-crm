@include('admin.users._row', ['user' => $user, 'roles' => $roles])

<div id="record-drawer" hx-swap-oob="innerHTML"></div>
