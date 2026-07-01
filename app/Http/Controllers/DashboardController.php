<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $recruitingPeople = Person::query()->whereNotNull('interest_level');

        $pipeline = collect(Person::INTEREST_LEVELS)
            ->map(fn (string $level) => [
                'level' => $level,
                'count' => (clone $recruitingPeople)
                    ->where('interest_level', $level)
                    ->count(),
            ]);

        return view('dashboard', [
            'stats' => [
                'churches' => Church::count(),
                'people' => (clone $recruitingPeople)->count(),
                'prospects' => (clone $recruitingPeople)->where('relationship_status', 'prospect')->count(),
            ],
            'pipeline' => $pipeline,
            'recentPeople' => (clone $recruitingPeople)
                ->with(['homeChurch', 'personRoles'])
                ->latest()
                ->take(5)
                ->get(),
        ]);
    }
}
