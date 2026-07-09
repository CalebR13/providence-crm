<div id="person-drawer-modal"></div>

@include('people._drawer-recent-activity-card', [
    'person' => $person,
    'recentActivityItems' => $recentActivityItems,
    'oob' => true,
])
