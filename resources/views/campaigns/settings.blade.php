<x-app-layout>
    <x-slot name="header"><div><a href="{{ route('campaigns.index') }}" class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-300 hover:text-white">Campaigns</a><h1 class="mt-1 text-3xl font-semibold text-white">{{ $campaign->name }}</h1><p class="mt-2 text-sm text-slate-300">Campaign settings</p></div></x-slot>
    <div class="crm-shell space-y-5 py-5">
        @include('campaigns._tabs', ['active' => 'settings'])
        <x-flash-message />
        @if ($errors->any())<div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">{{ $errors->first() }}</div>@endif

        <section class="crm-panel p-6">
            <h2 class="text-xl font-semibold text-slate-950">Campaign details</h2>
            <form method="POST" action="{{ route('campaigns.update', $campaign) }}" class="mt-5 grid gap-4 md:grid-cols-3">@csrf @method('PATCH')
                <label class="block md:col-span-2"><span class="text-sm font-semibold text-slate-700">Name</span><input name="name" value="{{ old('name', $campaign->name) }}" class="crm-input mt-1" required></label>
                <label class="block"><span class="text-sm font-semibold text-slate-700">Status</span><select name="status" class="crm-select mt-1">@foreach (App\Models\Campaign::STATUSES as $status)<option value="{{ $status }}" @selected(old('status', $campaign->status) === $status)>{{ str($status)->headline() }}</option>@endforeach</select></label>
                <label class="block"><span class="text-sm font-semibold text-slate-700">Linked event year</span><select name="event_year_id" class="crm-select mt-1"><option value="">None</option>@foreach ($eventYears as $eventYear)<option value="{{ $eventYear->id }}" @selected((int) old('event_year_id', $campaign->event_year_id) === $eventYear->id)>{{ $eventYear->display_name }}</option>@endforeach</select></label>
                <label class="block"><span class="text-sm font-semibold text-slate-700">Starts</span><input type="date" name="starts_on" value="{{ old('starts_on', $campaign->starts_on?->format('Y-m-d')) }}" class="crm-input mt-1"></label>
                <label class="block"><span class="text-sm font-semibold text-slate-700">Ends</span><input type="date" name="ends_on" value="{{ old('ends_on', $campaign->ends_on?->format('Y-m-d')) }}" class="crm-input mt-1"></label>
                <label class="block md:col-span-3"><span class="text-sm font-semibold text-slate-700">Purpose</span><textarea name="purpose" rows="3" class="crm-textarea mt-1">{{ old('purpose', $campaign->purpose) }}</textarea></label>
                <div class="md:col-span-3 flex justify-end"><button class="crm-button-primary">Save campaign</button></div>
            </form>
        </section>

        <section class="crm-panel overflow-hidden">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-5"><div><h2 class="text-xl font-semibold text-slate-950">Stages</h2><p class="mt-1 text-sm text-slate-500">Default semantic stages are permanent. Unused custom stages may be deleted.</p></div><button type="button" hx-get="{{ route('campaigns.stages.drawer.create', $campaign) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary"><x-lucide-plus class="h-4 w-4" /> Add stage</button></div>
            <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"><tr><th class="px-6 py-3">Stage</th><th class="px-6 py-3">Category</th><th class="px-6 py-3">Status</th><th class="px-6 py-3">Usage</th><th class="px-6 py-3 text-right">Actions</th></tr></thead><tbody id="campaign-stage-rows" class="divide-y divide-slate-100 bg-white">@foreach ($stages as $stage) @include('campaigns.stages._row', compact('campaign', 'stage')) @endforeach</tbody></table></div>
        </section>
    </div>
</x-app-layout>
