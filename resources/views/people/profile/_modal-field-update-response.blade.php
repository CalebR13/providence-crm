<div id="person-drawer-modal"></div>

<template hx-swap-oob="outerHTML:#{{ $targetId }}">
    @include($view, $data)
</template>
