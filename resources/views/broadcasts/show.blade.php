<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Broadcasts</h2>
            <p class="mt-2 text-sm text-slate-300">Bulk email to people in Bridge.</p>
        </div>
    </x-slot>

    <div class="crm-shell space-y-4">
        @include('broadcasts._tabs', ['active' => 'broadcasts'])

        <x-flash-message />

        @include('broadcasts._broadcast-errors', ['fieldKeys' => []])

        <a href="{{ route('broadcasts.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-slate-950">
            <x-lucide-arrow-left class="h-4 w-4" />
            All broadcasts
        </a>

        <section class="crm-panel overflow-hidden">
            <div class="flex flex-col gap-3 border-b border-slate-200 px-6 py-5 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Broadcast</p>
                    <h3 class="mt-2 break-words text-xl font-semibold text-slate-950">{{ $broadcast->name }}</h3>
                    <p class="mt-1 break-words text-sm text-slate-600">{{ $broadcast->subject ?: '(no subject)' }}</p>
                </div>
                <a href="{{ route('broadcasts.recipients', $broadcast) }}" class="crm-button-secondary shrink-0 gap-2">
                    <x-lucide-users class="h-4 w-4" />
                    Recipients
                </a>
            </div>
            <dl class="grid gap-4 px-6 py-5 text-sm sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">From</dt>
                    <dd class="mt-1 break-words text-slate-800">
                        @if ($broadcast->from_address)
                            <span class="font-semibold">{{ $broadcast->from_name }}</span>
                            <span class="block text-slate-600">{{ $broadcast->from_address }}</span>
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Reply-To</dt>
                    <dd class="mt-1 break-words text-slate-800">{{ $broadcast->reply_to ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Sent by</dt>
                    <dd class="mt-1 text-slate-800">{{ $broadcast->sender?->name ?? $broadcast->creator?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Template</dt>
                    <dd class="mt-1 text-slate-800">{{ $broadcast->template?->name ?? '—' }}</dd>
                </div>
                <div class="sm:col-span-2 xl:col-span-4">
                    <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Audience</dt>
                    <dd class="mt-1 flex flex-wrap items-center gap-2 text-slate-800">
                        <span>{{ $broadcast->sourceLabel() }}</span>
                        @foreach ((array) $broadcast->audience_summary as $chip)
                            <span class="crm-chip">{{ $chip }}</span>
                        @endforeach
                        @if ($broadcast->audience_captured_at)
                            <span class="text-xs text-slate-500">captured {{ $broadcast->audience_captured_at->toDayDateTimeString() }}</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        @include('broadcasts._broadcast-progress')

        <section class="crm-panel overflow-hidden">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-5">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">What was sent</p>
                    <p class="mt-1 text-xs text-slate-500">Shown with sample values. Scripts and remote content other than https images are blocked.</p>
                </div>
                <a href="{{ route('broadcasts.preview', $broadcast) }}" target="_blank" rel="noopener" class="crm-button-secondary shrink-0 gap-2">
                    <x-lucide-eye class="h-4 w-4" />
                    Open
                </a>
            </div>
            <iframe
                sandbox
                src="{{ route('broadcasts.preview', $broadcast) }}"
                title="Preview of {{ $broadcast->name }}"
                class="block h-[720px] w-full bg-white"
                loading="lazy"
            ></iframe>
        </section>
    </div>
</x-app-layout>
