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
            'eventsNwbbcBlockedEmails' => AppSetting::eventsNwbbcBlockedEmailsText(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'school_year_starts_on' => ['required', 'date_format:m-d'],
            'events_nwbbc_blocked_emails' => ['nullable', 'string', 'max:10000'],
        ]);

        AppSetting::set(AppSetting::SCHOOL_YEAR_STARTS_ON, $validated['school_year_starts_on']);
        AppSetting::set(
            AppSetting::EVENTS_NWBBC_BLOCKED_EMAILS,
            AppSetting::normalizeEventsNwbbcBlockedEmailsText($validated['events_nwbbc_blocked_emails'] ?? '')
        );

        return back()->with('status', 'Settings updated.');
    }
}
