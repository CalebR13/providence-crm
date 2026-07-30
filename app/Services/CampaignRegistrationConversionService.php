<?php

namespace App\Services;

use App\Models\CampaignMember;
use App\Models\EventYear;
use App\Models\ImportRun;
use App\Models\Person;
use Illuminate\Support\Carbon;

class CampaignRegistrationConversionService
{
    public function convert(
        EventYear $eventYear,
        Person $person,
        string $registrationId,
        ?string $eventsPersonId,
        Carbon $registeredAt,
        ?ImportRun $importRun = null,
    ): int {
        $converted = 0;
        CampaignMember::query()
            ->where('person_id', $person->id)
            ->whereNull('inactive_at')
            ->whereNull('suppressed_at')
            ->whereHas('campaign', fn ($query) => $query->where('event_year_id', $eventYear->id)->where('status', 'active'))
            ->with('campaign')
            ->get()
            ->each(function (CampaignMember $member) use ($registrationId, $eventsPersonId, $registeredAt, $importRun, &$converted): void {
                $registered = $member->campaign->stages()->where('key', 'registered')->first();
                if (! $registered) {
                    return;
                }

                $before = $member->current_stage_id;
                app(CampaignMemberService::class)->changeStage(
                    member: $member,
                    stage: $registered,
                    source: 'events_nwbbc',
                    sourceReference: 'registration:'.hash('sha256', $registrationId."\0".$eventsPersonId),
                    importRun: $importRun,
                    occurredAt: $registeredAt,
                    metadata: [
                        'events_registration_id' => $registrationId,
                        'events_person_id' => $eventsPersonId,
                    ],
                );
                if ((int) $before !== (int) $registered->id) {
                    $converted++;
                }
            });

        return $converted;
    }
}
