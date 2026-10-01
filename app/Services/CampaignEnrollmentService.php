<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\CampaignStage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class CampaignEnrollmentService
{
    public function __construct(private CampaignMemberService $members) {}

    /**
     * @param  array<int, User>  $callersByPersonId
     * @return array{added: int, skipped: int, failed: int}
     */
    public function enroll(Builder $people, Campaign $campaign, CampaignStage $stage, ?User $caller, User $actor, string $source = 'manual', array $callersByPersonId = []): array
    {
        $campaign->refresh()->ensureActive();
        $result = ['added' => 0, 'skipped' => 0, 'failed' => 0];

        $people->select('people.*')->distinct()->reorder('people.id')->chunkById(200, function ($people) use ($campaign, $stage, $caller, $actor, $source, $callersByPersonId, &$result): void {
            $existing = CampaignMember::query()
                ->where('campaign_id', $campaign->id)
                ->whereIn('person_id', $people->pluck('id'))
                ->pluck('person_id')
                ->map(fn ($id) => (int) $id);

            foreach ($people as $person) {
                if ($existing->contains((int) $person->id)) {
                    $result['skipped']++;

                    continue;
                }

                try {
                    $member = $this->members->addMember($campaign, $person, $stage, $actor, $source);
                    $assignee = $callersByPersonId[$person->id] ?? $caller;
                    if ($assignee) {
                        $this->members->assign($member, $assignee, $actor, $source);
                    }
                    $result['added']++;
                } catch (Throwable $exception) {
                    report($exception);
                    $result['failed']++;
                }
            }
        }, 'people.id', 'id');

        return $result;
    }

    public function status(array $result): string
    {
        return number_format($result['added']).' added, '.number_format($result['skipped']).' skipped, '.number_format($result['failed']).' failed.';
    }
}
