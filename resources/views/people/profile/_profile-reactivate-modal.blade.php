<div id="person-drawer-modal">
    @php
        $currentStage = old('engagement_stage', $person->recruitingProfile?->engagement_stage ?: App\Models\Person::DEFAULT_RECRUITING_ENGAGEMENT_STAGE);
        $inactiveReason = $person->recruitingProfile?->inactive_reason;
        $inactiveReasonLabel = $inactiveReason
            ? (App\Models\RecruitingProfile::INACTIVE_REASONS[$inactiveReason] ?? str($inactiveReason)->replace('_', ' ')->title())
            : null;
    @endphp

    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/45 p-3 sm:p-4" onclick="if (event.target === this) document.getElementById('person-drawer-modal')?.replaceChildren()">
        <div class="max-h-[92vh] w-full max-w-xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-600">Reactivate Recruiting Profile</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $person->full_name }}</h3>
                    @if ($inactiveReasonLabel)
                        <p class="mt-1 text-xs text-slate-500">Inactive reason: {{ $inactiveReasonLabel }}</p>
                    @endif
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" aria-label="Close reactivation form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form method="POST" action="{{ route('people.profile.recruiting.reactivate', $person) }}" hx-post="{{ route('people.profile.recruiting.reactivate', $person) }}" hx-target="#person-profile-cards" hx-swap="outerHTML" class="space-y-4 p-5">
                @csrf

                <div class="rounded-xl bg-cyan-50/70 p-3 text-sm leading-6 text-cyan-900 ring-1 ring-cyan-100">
                    This will make the recruiting profile active again while keeping the rest of this person's profiles unchanged.
                </div>

                <div>
                    <x-input-label value="Stage" />
                    <select name="engagement_stage" class="crm-select mt-1" required autofocus>
                        @foreach (App\Models\Person::RECRUITING_ENGAGEMENT_STAGES as $stageLabel => $stageValue)
                            <option value="{{ $stageValue }}" @selected($currentStage === $stageValue)>{{ $stageLabel }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('engagement_stage')" class="mt-2" />
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" class="crm-button-secondary">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2"><x-lucide-user-check class="h-4 w-4" />Reactivate profile</button>
                </div>
            </form>
        </div>
    </div>
</div>
