@php
    $stages = $member->campaign->stages->where('is_active', true)->sortBy('position');
    $doNotCallStage = $stages->firstWhere('key', 'do_not_call');
    $selectedStageId = (int) old('stage_id', $member->current_stage_id);
@endphp

<div id="campaign-member-modal">
    <div class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/45 p-3 sm:p-4" onclick="if (event.target === this) document.getElementById('campaign-member-modal')?.replaceChildren()">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 bg-slate-50/80 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-700">Record Campaign Outcome</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $member->person->full_name }}</h3>
                    <p class="mt-1 text-xs text-slate-500">Current stage: <span class="font-semibold text-slate-700">{{ $member->currentStage?->name ?: 'No stage' }}</span></p>
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('campaign-member-modal')?.replaceChildren()" aria-label="Close campaign outcome form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form method="POST" action="{{ route('campaign-members.outcome.store', $member) }}" hx-patch="{{ route('campaign-members.outcome.store', $member) }}" hx-target="#campaign-member-modal" hx-swap="outerHTML" x-data="{ selectedStage: @js($selectedStageId), doNotCallStage: @js($doNotCallStage?->id) }" class="max-h-[calc(92vh-5rem)] overflow-y-auto">
                @csrf
                @method('PATCH')
                <div class="space-y-5 px-5 pb-5 pt-4">
                    <div>
                        <label for="campaign-outcome-stage" class="flex items-center gap-1 text-sm font-semibold text-slate-700">
                            New stage
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>
                        <select id="campaign-outcome-stage" name="stage_id" x-model.number="selectedStage" class="crm-select mt-2" required autofocus>
                            @foreach ($stages as $stage)
                                <option value="{{ $stage->id }}">{{ $stage->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('stage_id')" class="mt-2" />
                    </div>

                    <div>
                        <label for="campaign-outcome-body" class="flex items-center gap-1 text-sm font-semibold text-slate-700">
                            Campaign note
                            <span x-show="selectedStage === doNotCallStage" class="text-rose-500" aria-hidden="true">*</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-500" x-text="selectedStage === doNotCallStage ? 'Record why this person should not be called.' : 'Optional context for this campaign decision.'"></p>
                        <x-markdown-editor id="campaign-outcome-body" name="body" :value="old('body')" :rows="5" placeholder="Add context for this outcome..." />
                        <x-input-error :messages="$errors->get('body')" class="mt-2" />
                    </div>

                    <div x-show="selectedStage === doNotCallStage" class="rounded-2xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">
                        <div class="flex items-start gap-2">
                            <x-lucide-phone-off class="mt-0.5 h-4 w-4 shrink-0" />
                            <p>This removes the person from this campaign's calling queue. It is different from recording a "No" response.</p>
                        </div>
                    </div>
                </div>

                <div class="sticky bottom-0 flex items-center justify-end gap-2 border-t border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
                    <button type="button" class="crm-button-secondary" onclick="document.getElementById('campaign-member-modal')?.replaceChildren()">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2">
                        <x-lucide-check class="h-4 w-4" /> Record outcome
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
