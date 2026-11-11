{{-- Expects: $sender (App\Services\EmailBroadcasts\SenderIdentity) --}}
<section class="crm-panel overflow-hidden">
    <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-5">
        <div>
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Sender</p>
            <p class="mt-1 text-sm text-slate-500">Taken from your profile when the broadcast is sent.</p>
        </div>
        <a href="{{ route('profile.edit') }}" class="crm-button-secondary shrink-0 gap-2">
            <x-lucide-user-pen class="h-4 w-4" />
            Change
        </a>
    </div>
    <dl class="grid gap-4 px-6 py-5 text-sm sm:grid-cols-2">
        <div>
            <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">From</dt>
            <dd class="mt-1 break-words text-slate-800">
                <span class="font-semibold">{{ $sender->fromName }}</span>
                <span class="block text-slate-600">{{ $sender->fromAddress }}</span>
            </dd>
        </div>
        <div>
            <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Reply-To</dt>
            <dd class="mt-1 break-words text-slate-800">{{ $sender->replyTo ?: 'Not set (replies go to the From address)' }}</dd>
        </div>
    </dl>
</section>
