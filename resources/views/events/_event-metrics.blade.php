<div id="event-metrics" class="grid gap-4 sm:grid-cols-2" @if ($oob ?? false) hx-swap-oob="outerHTML" @endif>
    <div class="crm-panel p-4 sm:p-5">
        <p class="crm-muted">Registered</p>
        <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $registeredCount }}</p>
    </div>
    <div class="crm-panel p-4 sm:p-5">
        <p class="crm-muted">Attended</p>
        <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $attendedCount }}</p>
    </div>
    <div class="crm-panel p-4 sm:p-5">
        <p class="crm-muted">People</p>
        <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $personCount }}</p>
    </div>
    <div class="crm-panel p-4 sm:p-5">
        <p class="crm-muted">Churches</p>
        <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $churchCount }}</p>
    </div>
</div>
