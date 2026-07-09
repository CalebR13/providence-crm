@include('segments._church-filter-options', [
    'churches' => $churches,
    'selectedChurchIds' => $selectedChurchIds ?? [],
    'churchStatus' => $churchStatus ?? '',
    'fieldIdPrefix' => 'recruiting_church_filter',
    'clearEvent' => 'clear-recruiting-churches',
    'countAttribute' => 'active_prospect_count',
    'countLabel' => 'prospect',
    'emptyMessage' => 'No churches have active recruits.',
])
