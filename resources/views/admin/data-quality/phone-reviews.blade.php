<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-sky-300">Data Quality / Phones</p>
                <h2 class="mt-2 text-3xl font-semibold text-white">Phone classification review</h2>
                <p class="mt-2 max-w-3xl text-sm text-slate-300">Classify legacy person numbers using current church relationships and exact church-phone matches.</p>
            </div>
            <a href="{{ route('admin.data-quality.index') }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Back to Data Quality</a>
        </div>
    </x-slot>

    <div class="crm-shell space-y-4">
        @include('admin.data-quality._tabs', ['tabs' => $tabs])

        @if (session('status'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <p class="font-semibold">The review could not be saved. No phone values were changed.</p>
                @foreach ($errors->all() as $error)<p class="mt-1">{{ $error }}</p>@endforeach
            </div>
        @endif

        <div class="flex gap-2">
            @foreach (['pending' => 'Pending', 'reviewed' => 'Reviewed', 'stale' => 'Stale'] as $key => $label)
                <a href="{{ route('admin.data-quality.phone-reviews.index', ['status' => $key]) }}" @class(['rounded-full px-3 py-1.5 text-sm font-semibold', 'bg-slate-950 text-white' => $status === $key, 'bg-white text-slate-600' => $status !== $key])>{{ $label }} ({{ number_format($counts[$key] ?? 0) }})</a>
            @endforeach
        </div>

        <div class="crm-panel p-4 sm:p-6">
            <div class="overflow-x-auto rounded-2xl border border-slate-200">
                <table class="min-w-[1120px] divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500"><tr><th class="px-4 py-3 font-semibold">Person</th><th class="px-4 py-3 font-semibold">Phone</th><th class="px-4 py-3 font-semibold">Church evidence</th><th class="px-4 py-3 font-semibold">Decision</th></tr></thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($reviews as $review)
                            <tr class="align-top">
                                <td class="px-4 py-5">
                                    @if ($review->person)
                                        <a href="{{ route('people.show', $review->person) }}" class="font-semibold text-sky-700 hover:text-sky-900">{{ $review->person->full_name }}</a>
                                    @else
                                        <span class="font-semibold text-slate-700">{{ $review->person_snapshot['name'] ?? 'Deleted person' }}</span>
                                        <p class="mt-1 text-xs text-slate-400">Person record removed</p>
                                    @endif
                                </td>
                                <td class="px-4 py-5"><span class="font-semibold text-slate-950">{{ \App\Support\PhoneNumber::format($review->phone_snapshot) }}</span>@if (count($review->evidence['exact_church_match_ids'] ?? []))<p class="mt-2 text-xs font-semibold text-emerald-700">Exact linked church match</p>@endif</td>
                                <td class="px-4 py-5">
                                    @forelse ($review->evidence['churches'] ?? [] as $church)
                                        <div class="mb-2 rounded-xl border p-3 {{ $church['exact_phone_match'] ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200' }}">
                                            <p class="font-medium text-slate-950">{{ $church['name'] }}</p>
                                            <p class="mt-1 text-xs text-slate-500">{{ collect([$church['phone'] ? \App\Support\PhoneNumber::format($church['phone']) : null, ...$church['signals']])->filter()->join(' / ') }}</p>
                                        </div>
                                    @empty
                                        <span class="text-slate-400">No linked church evidence</span>
                                    @endforelse
                                </td>
                                <td class="px-4 py-5">
                                    @if ($review->status === 'pending' && $review->person)
                                        <form method="POST" action="{{ route('admin.data-quality.phone-reviews.review', $review) }}" class="space-y-2" x-data="{ decision: 'mobile' }">
                                            @csrf
                                            <select name="decision" x-model="decision" class="crm-select-dense w-full text-xs">
                                                <option value="mobile">Mobile</option><option value="home">Home</option><option value="church_only">Church only</option><option value="shared">Shared with church</option><option value="deferred">Defer</option>
                                            </select>
                                            <select name="phone_type" x-show="decision === 'shared'" class="crm-select-dense w-full text-xs"><option value="mobile">Person mobile</option><option value="home">Person home</option></select>
                                            <select name="selected_church_id" x-show="decision === 'church_only' || decision === 'shared'" class="crm-select-dense w-full text-xs">
                                                <option value="">Select linked church</option>
                                                @foreach ($review->evidence['churches'] ?? [] as $church)<option value="{{ $church['id'] }}">{{ $church['name'] }}{{ $church['exact_phone_match'] ? ' (exact match)' : '' }}</option>@endforeach
                                            </select>
                                            <textarea name="notes" rows="2" maxlength="2000" class="crm-input-dense w-full text-xs" placeholder="Decision notes"></textarea>
                                            <button class="crm-button-primary w-full text-xs">Save classification</button>
                                        </form>
                                    @else
                                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ str($review->decision ?: $review->status)->replace('_', ' ')->title() }}{{ $review->classified_phone_type ? ' ('.str($review->classified_phone_type)->title().')' : '' }}</span>
                                        @if ($review->notes)<p class="mt-2 text-xs text-slate-600">{{ $review->notes }}</p>@endif
                                        @if ($review->reviewed_at)<p class="mt-2 text-xs text-slate-400">{{ $review->reviewedBy?->name ?: 'Unknown user' }} / {{ $review->reviewed_at->format('M j, Y') }}</p>@endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-10 text-center text-slate-500">No {{ $status }} phone reviews.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-6">{{ $reviews->links() }}</div>
        </div>
    </div>
</x-app-layout>
