@include('people.profile._profile-cards', [
    'person' => $person,
    'recruiterOptions' => $recruiterOptions,
    'tagOptions' => $tagOptions,
])

<div id="person-drawer-modal" hx-swap-oob="true"></div>
