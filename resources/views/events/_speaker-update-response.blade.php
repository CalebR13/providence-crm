@include('events._speakers-card', ['oob' => true])

@if ($closeDrawer ?? false)
    <div id="record-drawer" hx-swap-oob="innerHTML"></div>
@else
    @include('events._speaker-drawer')
@endif
