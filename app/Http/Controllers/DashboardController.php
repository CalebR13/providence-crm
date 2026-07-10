<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        if ($request->user()->hasRole('recruiting')) {
            return $this->recruitingDashboard($request);
        }

        return $this->generalDashboard($request);
    }

    protected function generalDashboard(Request $request): View
    {
        $recruitingPeople = Person::query()->activeRecruiting();
        $currentUserId = $request->user()->id;

        $pipeline = collect(Person::INTEREST_LEVELS)
            ->map(fn (string $level) => [
                'level' => $level,
                'count' => (clone $recruitingPeople)
                    ->whereHas('recruitingProfile', fn ($query) => $query->where('engagement_stage', Person::stageFromInterestLevel($level)))
                    ->count(),
            ]);

        return view('dashboard', [
            'stats' => [
                'churches' => Church::count(),
                'assigned_to_me' => (clone $recruitingPeople)
                    ->whereHas('recruitingProfile', fn ($query) => $query->where('recruiter_id', $currentUserId))
                    ->count(),
                'prospects' => (clone $recruitingPeople)->count(),
            ],
            'pipeline' => $pipeline,
            'recentPeople' => (clone $recruitingPeople)
                ->with(['homeChurch', 'personRoles', 'recruitingProfile'])
                ->latest()
                ->take(5)
                ->get(),
        ]);
    }

    protected function recruitingDashboard(Request $request): View
    {
        $currentUserId = $request->user()->id;
        $staleCutoffAt = now()->subDays(30);
        $staleCutoff = $staleCutoffAt->toDateString();
        $activeRecruiting = fn (): Builder => Person::query()->activeRecruiting();
        $assignedToMe = fn (): Builder => $activeRecruiting()
            ->whereHas('recruitingProfile', fn (Builder $query) => $query->where('recruiter_id', $currentUserId));
        $unassigned = fn (): Builder => $activeRecruiting()
            ->whereHas('recruitingProfile', fn (Builder $query) => $query->whereNull('recruiter_id'));
        $personRelations = ['homeChurch', 'recruitingProfile.recruiter', 'tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status')];
        $quietFilter = fn (Builder $query) => $this->whereStaleCommunication($query, $staleCutoffAt);
        $lateStageFilter = fn (Builder $query) => $query->whereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->whereIn('engagement_stage', ['committed', 'applied']));
        $attentionFilter = function (Builder $query) use ($quietFilter, $lateStageFilter) {
            $query->where($quietFilter)
                ->orWhere($lateStageFilter)
                ->orWhere(fn (Builder $contactQuery) => $this->whereMissingContact($contactQuery));
        };

        $pipeline = collect(Person::INTEREST_LEVELS)
            ->map(fn (string $level) => [
                'level' => $level,
                'count' => $activeRecruiting()
                    ->whereHas('recruitingProfile', fn (Builder $query) => $query->where('engagement_stage', Person::stageFromInterestLevel($level)))
                    ->count(),
                'href' => route('recruiting.index', ['interest_level' => $level]),
            ]);

        $assignedPersonIds = $assignedToMe()->select('people.id');

        return view('dashboard.recruiting', [
            'stats' => [
                'active_recruits' => $activeRecruiting()->count(),
                'assigned_to_me' => $assignedToMe()->count(),
                'unassigned_recruiter' => $unassigned()->count(),
                'missing_contact' => $this->whereMissingContact($activeRecruiting())->count(),
                'applied' => $activeRecruiting()
                    ->whereHas('recruitingProfile', fn (Builder $query) => $query->where('engagement_stage', 'applied'))
                    ->count(),
                'quiet_mine' => $assignedToMe()->where($quietFilter)->count(),
                'needs_attention' => $assignedToMe()->where($attentionFilter)->count(),
                'attention_quiet' => $assignedToMe()->where($quietFilter)->count(),
                'attention_missing_contact' => $this->whereMissingContact($assignedToMe())->count(),
                'attention_late_stage' => $assignedToMe()->where($lateStageFilter)->count(),
            ],
            'pipeline' => $pipeline,
            'pipelineMax' => max(1, (int) $pipeline->max('count')),
            'attentionRecruits' => $this->withLastCommunicationAt($assignedToMe())
                ->with($personRelations)
                ->where($attentionFilter)
                ->orderByRaw("CASE WHEN (email IS NULL OR email = '') AND (phone IS NULL OR phone = '') THEN 0 ELSE 1 END")
                ->orderByRaw('CASE WHEN last_communication_at IS NULL THEN 0 ELSE 1 END')
                ->orderBy('last_communication_at')
                ->latest('updated_at')
                ->take(8)
                ->get(),
            'unassignedRecruits' => $unassigned()
                ->with($personRelations)
                ->orderByRaw('CASE WHEN last_activity_date IS NULL THEN 0 ELSE 1 END')
                ->latest('updated_at')
                ->take(6)
                ->get(),
            'recentActivities' => Activity::query()
                ->with(['creator:id,name', 'targets.target'])
                ->whereHas('targets', fn (Builder $query) => $query
                    ->where('target_type', Person::class)
                    ->whereIn('target_id', $assignedPersonIds))
                ->orderByDesc('occurred_at')
                ->take(8)
                ->get(),
            'staleCutoff' => $staleCutoff,
        ]);
    }

    protected function whereMissingContact(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $query) {
                $query->whereNull('email')->orWhere('email', '');
            })
            ->where(function (Builder $query) {
                $query->whereNull('phone')->orWhere('phone', '');
            });
    }

    protected function whereStaleCommunication(Builder $query, Carbon $cutoff): Builder
    {
        return $query
            ->whereNotExists($this->communicationExistsQuery())
            ->orWhereExists($this->communicationBeforeQuery($cutoff));
    }

    protected function withLastCommunicationAt(Builder $query): Builder
    {
        return $query->select('people.*')
            ->selectSub($this->lastCommunicationAtQuery(), 'last_communication_at');
    }

    protected function communicationExistsQuery()
    {
        return DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->where('activities.category', 'communication')
            ->whereColumn('activity_targets.target_id', 'people.id');
    }

    protected function communicationBeforeQuery(Carbon $cutoff)
    {
        return DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->where('activities.category', 'communication')
            ->whereColumn('activity_targets.target_id', 'people.id')
            ->groupBy('activity_targets.target_id')
            ->havingRaw('MAX(activities.occurred_at) <= ?', [$cutoff]);
    }

    protected function lastCommunicationAtQuery()
    {
        return DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->where('activities.category', 'communication')
            ->whereColumn('activity_targets.target_id', 'people.id')
            ->selectRaw('MAX(activities.occurred_at)');
    }
}
