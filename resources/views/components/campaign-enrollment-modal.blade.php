@props(['campaigns', 'callers'])

@php
    $stagesByCampaign = $campaigns->mapWithKeys(fn ($campaign) => [
        (string) $campaign->id => $campaign->stages->map(fn ($stage) => ['id' => $stage->id, 'name' => $stage->name])->values(),
    ]);
@endphp

<template x-teleport="body">
<div
    x-show="selectionCount() > 0 && bulkCampaignOpen"
    x-transition.opacity
    class="crm-print-exclude fixed inset-0 z-50 flex items-center justify-center bg-slate-950/30 p-4"
    style="display: none;"
    @click.self="bulkCampaignOpen = false"
    x-data='{ campaignId: "", stageId: "", callerId: "", stagesByCampaign: @json($stagesByCampaign) }'
>
    <div class="w-full max-w-md rounded-2xl border border-sky-200 bg-white p-5 text-sm text-slate-700 shadow-2xl shadow-slate-950/20">
        <form class="space-y-4" @submit.prevent="submitBulkCampaign(campaignId, stageId, callerId)">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-sky-600">Add to campaign</p>
                <p class="mt-1 text-sm text-slate-500"><span x-text="selectionCountText()"></span> selected people will share the same initial stage and caller. Existing members will be skipped.</p>
            </div>
            <label class="block">
                <span class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Campaign</span>
                <select x-model="campaignId" @change="stageId = ''" class="crm-select mt-1" required>
                    <option value="" disabled>Select campaign</option>
                    @foreach ($campaigns as $campaign)
                        <option value="{{ $campaign->id }}">{{ $campaign->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Initial stage</span>
                <select x-model="stageId" class="crm-select mt-1" required :disabled="!campaignId">
                    <option value="" disabled>Select stage</option>
                    <template x-for="stage in (stagesByCampaign[campaignId] || [])" :key="stage.id">
                        <option :value="String(stage.id)" x-text="stage.name"></option>
                    </template>
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Caller</span>
                <select x-model="callerId" class="crm-select mt-1">
                    <option value="">Unassigned</option>
                    @foreach ($callers as $caller)
                        <option value="{{ $caller->id }}">{{ $caller->name }}</option>
                    @endforeach
                </select>
            </label>
            <div class="flex items-center justify-between gap-2 border-t border-slate-200 pt-4">
                <button type="button" class="text-sm font-semibold text-slate-500 hover:text-slate-900" @click="bulkCampaignOpen = false">Cancel</button>
                <button type="submit" class="crm-button-primary">Add to campaign</button>
            </div>
        </form>
    </div>
</div>
</template>
