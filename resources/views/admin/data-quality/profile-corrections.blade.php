<x-app-layout>
    <x-slot name="header">
        <div class="flex items-end justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-sky-300">Data Quality / Old Paths</p>
                <h2 class="mt-2 text-3xl font-semibold text-white">Profile corrections</h2>
                <p class="mt-2 text-sm text-slate-300">Review one reusable profile field at a time. Event-only details do not belong here.</p>
            </div>
            <a href="{{ route('admin.data-quality.index') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Back to Data Quality</a>
        </div>
    </x-slot>

    <div class="crm-shell space-y-4">
        @if ($conflict)
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm font-medium text-amber-900">{{ $conflict }}</div>
        @endif
        @if (session('status'))
            <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm font-medium text-emerald-900">{{ session('status') }}</div>
        @endif
        <div class="flex gap-2">
            <a href="{{ route('admin.data-quality.profile-corrections.index') }}" @class(['crm-button-secondary', 'bg-slate-950 text-white' => $queueStatus === 'pending'])>Pending</a>
            <a href="{{ route('admin.data-quality.profile-corrections.index', ['status' => 'reviewed']) }}" @class(['crm-button-secondary', 'bg-slate-950 text-white' => $queueStatus === 'reviewed'])>Reviewed</a>
        </div>

        <div class="space-y-4">
            @forelse ($proposals as $proposal)
                <article class="crm-panel p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-700">{{ str($proposal->field)->replace('_', ' ')->title() }}</p>
                            <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $proposal->person?->full_name ?? 'Unavailable person' }}</h3>
                            <p class="mt-1 text-xs text-slate-500">Proposal {{ $proposal->public_uuid }} · observed revision {{ $proposal->observed_profile_revision }}</p>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold uppercase text-slate-700">{{ $proposal->status }}</span>
                    </div>
                    <dl class="mt-4 grid gap-3 md:grid-cols-2">
                        <div class="rounded-lg bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase text-slate-500">Current / from</dt><dd class="mt-1 whitespace-pre-wrap text-sm text-slate-900">{{ $proposal->from_value ?? 'Blank' }}</dd></div>
                        <div class="rounded-lg bg-sky-50 p-3"><dt class="text-xs font-semibold uppercase text-sky-700">Proposed / to</dt><dd class="mt-1 whitespace-pre-wrap text-sm text-slate-900">{{ $proposal->to_value ?? 'Blank' }}</dd></div>
                    </dl>
                    <p class="mt-3 text-sm text-slate-600">{{ $proposal->reason }}</p>

                    @if ($proposal->status === 'pending' && $canReview)
                        <form method="POST" action="{{ route('admin.data-quality.profile-corrections.review', $proposal) }}" class="mt-4 grid gap-3 border-t border-slate-200 pt-4 md:grid-cols-[12rem_1fr_auto]">
                            @csrf
                            <select name="decision" class="crm-input" required>
                                <option value="accepted">Accept</option>
                                <option value="rejected">Reject</option>
                                <option value="superseded">Supersede</option>
                            </select>
                            <input name="reason" class="crm-input" maxlength="500" required placeholder="Review reason" value="{{ old('reason') }}">
                            <button class="crm-button-primary" type="submit">Record review</button>
                        </form>
                    @elseif ($proposal->reviewAction)
                        <p class="mt-4 border-t border-slate-200 pt-3 text-xs text-slate-500">Resulting profile revision {{ $proposal->reviewAction->resulting_profile_revision }} · {{ $proposal->reviewed_at?->format('M j, Y g:i A') }}</p>
                    @endif
                </article>
            @empty
                <div class="crm-panel p-8 text-center text-sm text-slate-500">No {{ $queueStatus }} profile correction proposals.</div>
            @endforelse
        </div>
        {{ $proposals->links() }}
    </div>
</x-app-layout>
