@php($items = $run->reviewItems ?? collect())
@if ($run->mode === 'dry-run' && $run->status === 'completed')
    <section class="rounded-2xl border border-sky-200 bg-sky-50 p-4"><div class="flex items-center justify-between gap-3"><div><p class="font-semibold text-slate-950">Import reviewed rows</p><p class="mt-1 text-xs text-sky-900">Pending rows remain skipped; approved choices are applied idempotently.</p></div><form method="POST" action="{{ route('import.coda-prospects.runs.import-approved', $run) }}">@csrf<button class="crm-button-primary" type="submit">Import approved</button></form></div></section>
@endif
@if ($items->isNotEmpty())
    <section class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4"><p class="text-xs font-bold uppercase tracking-wide text-amber-700">Coda reconciliation review</p><div class="mt-4 space-y-3">
        @foreach ($items as $item)
            @php($row = $item->source_payload ?? [])
            <article class="rounded-xl border border-slate-200 bg-white p-4"><div class="flex justify-between gap-3"><div><p class="font-semibold text-slate-950">{{ trim(($row['first_name'] ?? '').' '.($row['last_name'] ?? '')) ?: 'Invalid row' }}</p><p class="text-xs text-slate-500">Coda {{ $item->source_key }} · {{ str($item->proposed_action)->headline() }}</p></div><span class="text-xs font-bold uppercase text-slate-500">{{ $item->status }}</span></div>
                @foreach ($item->warnings ?? [] as $warning)<p class="mt-2 rounded-lg bg-amber-100 px-3 py-2 text-xs text-amber-900">{{ $warning }}</p>@endforeach
                @unless ($item->applied_at)
                    <form method="POST" action="{{ route('import.coda-prospects.review-items.update', $item) }}" class="mt-4 grid gap-3">@csrf @method('PATCH')
                        <x-person-search-select name="selected_person_id" label="Existing person (for match)" :min-chars="2" />
                        <div class="grid gap-3 sm:grid-cols-2"><x-church-search-select name="selected_church_id" label="Church override (optional)" /><label class="block"><span class="text-sm font-semibold text-slate-700">Caller override</span><select name="selected_user_id" class="crm-select mt-1"><option value="">None</option>@foreach (App\Models\User::query()->assignableCampaignStaff()->orderBy('name')->get() as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></label></div>
                        <div class="flex flex-wrap gap-2"><button name="decision" value="match_person" class="crm-button-secondary" type="submit">Use existing person</button><button name="decision" value="create_person" class="crm-button-primary" type="submit">Approve create</button><button name="decision" value="skip" class="crm-button-secondary" type="submit">Skip</button></div>
                    </form>
                @endunless
            </article>
        @endforeach
    </div></section>
@endif
