@php
    $tableContext = $tableContext ?? ['campaign_id' => $member->campaign_id];
    $drawerUrl = route('campaign-members.drawer', array_merge(['campaignMember' => $member->id], $tableContext));
@endphp

<tr id="campaign-member-row-{{ $member->id }}" @if ($oob ?? false) hx-swap-oob="outerHTML" @endif class="hover:bg-cyan-50/50 {{ $member->suppressed_at ? 'bg-rose-50/40' : '' }}" data-row-id="{{ $member->id }}" data-email="{{ $member->person->email }}" data-name="{{ $member->person->full_name }}" data-primary="{{ $member->currentStage?->name }}" data-secondary="{{ $member->person->homeChurch?->display_name }}" data-phone="{{ $member->person->formatted_phone }}" data-url="{{ route('campaign-members.index', ['campaign_id' => $member->campaign_id, 'drawer' => 'campaign-members:'.$member->id]) }}">
    <td><input type="checkbox" value="{{ $member->id }}" :checked="isRowSelected('{{ $member->id }}')" @click="toggleRow('{{ $member->id }}', $event.target.checked, $event)" class="row-checkbox rounded border-slate-300 text-sky-600 focus:ring-sky-500"></td>
    @foreach ($selectedColumns as $key)
        @switch($key)
            @case('name')<td class="crm-sticky-col font-semibold text-slate-950"><a href="{{ route('campaign-members.index', ['campaign_id' => $member->campaign_id, 'drawer' => 'campaign-members:'.$member->id]) }}" hx-get="{{ $drawerUrl }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="campaign-members:{{ $member->id }}" class="hover:text-cyan-700">{{ $member->person->full_name }}</a>@if ($member->suppressed_at)<span class="ml-2 rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold uppercase text-rose-700">DNC</span>@endif</td>@break
            @case('profiles')<td class="min-w-64"><div class="flex flex-wrap gap-1.5">@forelse ($member->person->profileSummaries(auth()->user()) as $summary)<x-profile-summary-pill :summary="$summary" />@empty<span class="text-sm text-slate-400">Contact</span>@endforelse</div></td>@break
            @case('stage')<td>{{ $member->currentStage?->name ?: 'No stage' }}</td>@break
            @case('stage_age')<td>{{ $member->current_stage_entered_at?->diffForHumans(now(), true) ?: 'N/A' }}</td>@break
            @case('assignee')<td>{{ $member->currentAssignment?->user?->name ?: 'Unassigned' }}</td>@break
            @case('church')<td>{{ $member->person->homeChurch?->display_name ?: 'No church' }}</td>@break
            @case('last_call')<td>{{ App\Support\LocalDateTime::format($member->last_called_at, 'M j, Y') ?: 'Never' }}</td>@break
            @case('follow_up')<td @class(['font-semibold text-amber-700' => $member->next_follow_up_at?->isPast()])>{{ App\Support\LocalDateTime::format($member->next_follow_up_at, 'M j, g:i A') ?: 'None' }}</td>@break
            @case('phone')<td>{{ $member->person->formatted_phone ?: 'N/A' }}</td>@break
            @case('email')<td>{{ $member->person->email ?: 'N/A' }}</td>@break
            @case('source')<td>{{ $member->source ? str($member->source)->headline() : 'Manual' }}</td>@break
        @endswitch
    @endforeach
</tr>
