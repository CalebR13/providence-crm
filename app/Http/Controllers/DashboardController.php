<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $recruitingPeople = Person::query()->whereHas('recruitingProfile');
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
}
