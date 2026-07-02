<?php

namespace App\Http\Controllers;

use App\Models\EventYear;
use Illuminate\Http\RedirectResponse;

class EventYearController extends Controller
{
    public function destroy(EventYear $eventYear): RedirectResponse
    {
        if ($eventYear->attendances()->exists()) {
            return redirect()->route('events.show', $eventYear)
                ->with('status', 'Event years with attendance cannot be removed.');
        }

        $eventYear->delete();

        return redirect()->route('events.index')
            ->with('status', 'Event year removed successfully.');
    }
}
