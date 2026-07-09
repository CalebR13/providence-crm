<div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-emerald-950">
    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-emerald-700">Setup Link Ready</p>
    <p class="mt-2 text-sm">Share this link manually if needed. Welcome emails include the same link.</p>
    <div class="mt-3 flex flex-col gap-2 sm:flex-row">
        <input readonly value="{{ $inviteUrl }}" class="copy-target w-full rounded-xl border border-emerald-200 bg-white px-3 py-2 text-sm text-slate-900">
        <button type="button" data-copy-text="{{ $inviteUrl }}" class="copy-button rounded-xl border border-emerald-300 bg-white px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">Copy</button>
    </div>
</div>
