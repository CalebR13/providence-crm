<x-app-layout>
    <x-slot name="header">@include('campaigns._header', ['campaign' => $campaign, 'canManage' => true])</x-slot>
    <div class="crm-shell space-y-3 py-4">
        <x-flash-message />
        @if ($errors->any())<div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">{{ $errors->first() }}</div>@endif
        @unless ($campaign->isActive())<div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"><strong>This campaign is read-only.</strong> Change its status to Active to edit campaign details, stages, or members.</div>@endunless

        <section class="crm-panel p-6">
            <h2 class="text-xl font-semibold text-slate-950">Campaign details</h2>
            <form method="POST" action="{{ route('campaigns.update', $campaign) }}" class="mt-5 grid gap-4 md:grid-cols-3">@csrf @method('PATCH')
                <label class="block md:col-span-2"><span class="text-sm font-semibold text-slate-700">Name</span><input name="name" value="{{ old('name', $campaign->name) }}" class="crm-input mt-1" required @disabled(! $campaign->isActive())></label>
                <label class="block"><span class="text-sm font-semibold text-slate-700">Status</span><select name="status" class="crm-select mt-1">@foreach (App\Models\Campaign::STATUSES as $status)<option value="{{ $status }}" @selected(old('status', $campaign->status) === $status)>{{ str($status)->headline() }}</option>@endforeach</select></label>
                <label class="block"><span class="text-sm font-semibold text-slate-700">Linked event year</span><select name="event_year_id" class="crm-select mt-1" @disabled(! $campaign->isActive())><option value="">None</option>@foreach ($eventYears as $eventYear)<option value="{{ $eventYear->id }}" @selected((int) old('event_year_id', $campaign->event_year_id) === $eventYear->id)>{{ $eventYear->display_name }}</option>@endforeach</select><span class="mt-1 block text-xs text-slate-500">Active registrations move existing members to Registered.</span></label>
                <label class="block md:col-span-3"><span class="text-sm font-semibold text-slate-700">Purpose</span><textarea name="purpose" rows="3" class="crm-textarea mt-1" @disabled(! $campaign->isActive())>{{ old('purpose', $campaign->purpose) }}</textarea></label>
                <fieldset class="md:col-span-3" @disabled(! $campaign->isActive())>
                    <legend class="text-sm font-semibold text-slate-700">Caller roster</legend>
                    <p class="mt-1 text-xs text-slate-500">Only rostered active users can receive caller assignments. Callers with active assignments must be reassigned before removal.</p>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($activeUsers as $user)
                            <label class="flex items-start gap-3 rounded-xl border border-slate-200 px-3 py-2.5">
                                <input type="checkbox" name="caller_ids[]" value="{{ $user->id }}" class="mt-0.5 rounded border-slate-300 text-cyan-600 focus:ring-cyan-500" @checked(in_array($user->id, old('caller_ids', $campaign->callers->pluck('id')->all())))>
                                <span class="min-w-0"><span class="block truncate text-sm font-semibold text-slate-800">{{ $user->name }}</span><span class="block truncate text-xs text-slate-500">{{ $user->email }}</span></span>
                            </label>
                        @endforeach
                        @foreach ($campaign->callers->whereNotNull('disabled_at') as $user)
                            <input type="hidden" name="caller_ids[]" value="{{ $user->id }}">
                            <div class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-slate-500">
                                <x-lucide-user-x class="mt-0.5 h-4 w-4 shrink-0" />
                                <span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ $user->name }}</span><span class="block truncate text-xs">Inactive, retained for assignment history</span></span>
                            </div>
                        @endforeach
                    </div>
                    @if ($activeUsers->isEmpty())<p class="mt-3 text-sm text-slate-500">No active users are available.</p>@endif
                </fieldset>
                <div class="md:col-span-3 flex justify-end"><button class="crm-button-primary">Save campaign</button></div>
            </form>
        </section>

        <section class="crm-panel overflow-hidden">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-5"><div><h2 class="text-xl font-semibold text-slate-950">Stages</h2><p class="mt-1 text-sm text-slate-500">Default semantic stages are permanent. Unused custom stages may be deleted.</p></div>@if ($campaign->isActive())<button type="button" hx-get="{{ route('campaigns.stages.drawer.create', $campaign) }}" hx-target="#record-drawer" hx-swap="innerHTML" class="crm-button-primary"><x-lucide-plus class="h-4 w-4" /> Add stage</button>@endif</div>
            <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"><tr><th class="px-6 py-3">Stage</th><th class="px-6 py-3">Category</th><th class="px-6 py-3">Status</th><th class="px-6 py-3">Usage</th><th class="px-6 py-3 text-right">Actions</th></tr></thead><tbody id="campaign-stage-rows" class="divide-y divide-slate-100 bg-white">@foreach ($stages as $stage) @include('campaigns.stages._row', compact('campaign', 'stage')) @endforeach</tbody></table></div>
        </section>
    </div>
</x-app-layout>
