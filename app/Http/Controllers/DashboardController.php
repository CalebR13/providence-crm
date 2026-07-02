<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $recruitingPeople = Person::query()->whereHas('recruitingProfile');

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
                'people' => (clone $recruitingPeople)->count(),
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
