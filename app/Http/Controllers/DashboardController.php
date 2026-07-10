<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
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
        $staleCutoff = now()->subDays(30)->toDateString();
        $activeRecruiting = fn (): Builder => Person::query()->activeRecruiting();
        $assignedToMe = fn (): Builder => $activeRecruiting()
            ->whereHas('recruitingProfile', fn (Builder $query) => $query->where('recruiter_id', $currentUserId));
        $unassigned = fn (): Builder => $activeRecruiting()
            ->whereHas('recruitingProfile', fn (Builder $query) => $query->whereNull('recruiter_id'));
        $personRelations = ['homeChurch', 'recruitingProfile.recruiter', 'tags' => fn ($query) => $query->active()->select('tags.id', 'name', 'slug', 'type', 'status')];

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
                'quiet_mine' => $assignedToMe()
                    ->where(fn (Builder $query) => $query->whereNull('last_activity_date')->orWhereDate('last_activity_date', '<=', $staleCutoff))
                    ->count(),
            ],
            'pipeline' => $pipeline,
            'pipelineMax' => max(1, (int) $pipeline->max('count')),
            'attentionRecruits' => $assignedToMe()
                ->with($personRelations)
                ->where(function (Builder $query) use ($staleCutoff) {
                    $query->whereNull('last_activity_date')
                        ->orWhereDate('last_activity_date', '<=', $staleCutoff)
                        ->orWhereHas('recruitingProfile', fn (Builder $profileQuery) => $profileQuery->whereIn('engagement_stage', ['committed', 'applied']))
                        ->orWhere(fn (Builder $contactQuery) => $this->whereMissingContact($contactQuery));
                })
                ->orderByRaw('CASE WHEN last_activity_date IS NULL THEN 0 ELSE 1 END')
                ->orderBy('last_activity_date')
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
}
