@include('campaign-members._drawer', array_merge($drawerData, ['tableContext' => $tableContext]))
@include('campaign-members._metrics', ['campaign' => $member->campaign, 'stats' => $stats, 'oob' => true])
@if ($rowVisible)
    @include('campaign-members._row', ['member' => $member, 'selectedColumns' => $selectedColumns, 'tableContext' => $tableContext, 'oob' => true])
@else
    <tr id="campaign-member-row-{{ $member->id }}" hx-swap-oob="delete"></tr>
@endif
