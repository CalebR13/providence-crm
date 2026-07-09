<div id="person-drawer-modal"></div>

@include('people._drawer-notes-card', [
    'person' => $person,
    'noteItems' => $noteItems,
    'oob' => true,
])
