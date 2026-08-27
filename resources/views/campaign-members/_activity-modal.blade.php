@php
    $stages = $member->campaign->stages->where('is_active', true)->sortBy('position');
    $doNotCallStage = $stages->firstWhere('key', 'do_not_call');
    $selectedType = old('type', array_key_exists('call', $types) ? 'call' : array_key_first($types));
    $selectedStageId = (int) old('stage_id', 0);
    $initialOccurredAt = old('occurred_at', App\Support\LocalDateTime::local(now())?->format('Y-m-d\TH:i'));
    $initialFollowUpAt = old('follow_up_at');
    $tableContext = $tableContext ?? ['campaign_id' => $member->campaign_id];
    $activityUrl = route('campaign-members.activities.store', array_merge(['campaignMember' => $member->id], $tableContext));
@endphp

<div id="campaign-member-modal">
    <div class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/45 p-3 sm:p-4" onclick="if (event.target === this) document.getElementById('campaign-member-modal')?.replaceChildren()">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 bg-slate-50/80 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">Add campaign activity</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $member->person->full_name }}</h3>
                    <p class="mt-1 text-xs text-slate-500">Log what happened, then optionally move this person to a new campaign stage.</p>
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('campaign-member-modal')?.replaceChildren()" aria-label="Close activity form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form method="POST" action="{{ $activityUrl }}" hx-post="{{ $activityUrl }}" hx-target="#campaign-member-modal" hx-swap="outerHTML" x-data="{ selectedStage: @js($selectedStageId), doNotCallStage: @js($doNotCallStage?->id) }" class="max-h-[calc(92vh-5rem)] overflow-y-auto">
                @csrf
                <div class="space-y-5 px-5 pb-5 pt-4">
                    <div>
                        <label for="campaign-activity-type" class="flex items-center gap-1 text-sm font-semibold text-slate-700">
                            Activity type
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>
                        <select id="campaign-activity-type" name="type" class="crm-select mt-2" required autofocus>
                            @foreach ($types as $value => $label)
                                <option value="{{ $value }}" @selected($selectedType === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('type')" class="mt-2" />
                    </div>

                    <div>
                        <label for="campaign-activity-title" class="text-sm font-semibold text-slate-700">Activity title <span class="font-normal text-slate-400">(optional)</span></label>
                        <input id="campaign-activity-title" name="title" type="text" value="{{ old('title') }}" class="crm-input mt-2" placeholder="Leave blank to use the activity type">
                        <x-input-error :messages="$errors->get('title')" class="mt-2" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="block">
                            <span class="text-sm font-semibold text-slate-700">Activity date and time</span>
                            <input type="datetime-local" name="occurred_at" value="{{ $initialOccurredAt }}" class="crm-input mt-2" required>
                            <x-input-error :messages="$errors->get('occurred_at')" class="mt-2" />
                        </label>
                        <label class="block">
                            <span class="text-sm font-semibold text-slate-700">Follow-up date and time <span class="font-normal text-slate-400">(optional)</span></span>
                            <input type="datetime-local" name="follow_up_at" value="{{ $initialFollowUpAt }}" class="crm-input mt-2">
                            <x-input-error :messages="$errors->get('follow_up_at')" class="mt-2" />
                        </label>
                    </div>

                    <div>
                        <label for="campaign-activity-stage" class="flex items-center gap-1 text-sm font-semibold text-slate-700">Change campaign stage <span class="font-normal text-slate-400">(optional)</span></label>
                        <select id="campaign-activity-stage" name="stage_id" x-model.number="selectedStage" class="crm-select mt-2">
                            <option value="">Keep current stage ({{ $member->currentStage?->name ?: 'No stage' }})</option>
                            @foreach ($stages as $stage)
                                <option value="{{ $stage->id }}">{{ $stage->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Choose a stage only when this activity changes where the person is in the campaign.</p>
                        <x-input-error :messages="$errors->get('stage_id')" class="mt-2" />
                    </div>

                    <div>
                        <label for="campaign-activity-body" class="flex items-center gap-1 text-sm font-semibold text-slate-700">
                            Notes <span x-show="selectedStage === doNotCallStage" class="text-rose-500" aria-hidden="true">*</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-500" x-text="selectedStage === doNotCallStage ? 'A reason is required when moving someone to Do Not Call.' : 'Optional details about the conversation or activity.'"></p>
                        <x-markdown-editor id="campaign-activity-body" name="body" :value="old('body')" :rows="4" placeholder="What happened?" />
                        <x-input-error :messages="$errors->get('body')" class="mt-2" />
                    </div>

                    <div x-show="selectedStage === doNotCallStage" class="rounded-2xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">
                        <div class="flex items-start gap-2">
                            <x-lucide-phone-off class="mt-0.5 h-4 w-4 shrink-0" />
                            <p>This removes the person from this campaign's calling queue. It is different from recording a negative response.</p>
                        </div>
                    </div>
                </div>

                <div class="sticky bottom-0 flex items-center justify-end gap-2 border-t border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
                    <button type="button" class="crm-button-secondary" onclick="document.getElementById('campaign-member-modal')?.replaceChildren()">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2">
                        <x-lucide-plus class="h-4 w-4" /> Save activity
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
