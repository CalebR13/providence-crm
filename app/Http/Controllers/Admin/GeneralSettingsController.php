<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GeneralSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.general', [
            'schoolYearStartsOn' => AppSetting::schoolYearStartsOn(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'school_year_starts_on' => ['required', 'date_format:m-d'],
        ]);

        AppSetting::set(AppSetting::SCHOOL_YEAR_STARTS_ON, $validated['school_year_starts_on']);

        return back()->with('status', 'Settings updated.');
    }
}
