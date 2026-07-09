<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $activity->title }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ $typeLabels[$activity->type] ?? str($activity->type)->replace('_', ' ')->title() }} · {{ \App\Support\LocalDateTime::format($activity->occurred_at) }}</p>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('activities.edit', $activity) }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Edit</a>
                <form method="POST" action="{{ route('activities.destroy', $activity) }}" onsubmit="return confirm('Delete this recruiting activity?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary bg-white/10 text-white hover:bg-red-500/80">Delete</button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="crm-muted">Type</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $typeLabels[$activity->type] ?? str($activity->type)->replace('_', ' ')->title() }}</p>
                </div>
                <div>
                    <p class="crm-muted">Category</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ str($activity->category)->replace('_', ' ')->title() }}</p>
                </div>
                <div>
                    <p class="crm-muted">Source</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $activity->source ? str($activity->source)->replace('_', ' ')->title() : 'Manual' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Occurred</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ \App\Support\LocalDateTime::format($activity->occurred_at) }}</p>
                </div>
            </div>

            <div class="mt-8">
                <p class="crm-muted">Targets</p>
                <div class="mt-3 space-y-3">
                    @forelse ($activity->targets as $target)
                        @php($model = $target->target)
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3">
                            <p class="font-semibold text-slate-950">{{ $model?->display_name ?? $model?->full_name ?? $model?->name ?? 'Missing target' }}</p>
                            <p class="mt-1 text-xs font-medium uppercase tracking-[0.14em] text-slate-400">{{ collect([class_basename($target->target_type), $target->role ? str($target->role)->replace('_', ' ')->title() : null])->filter()->join(' · ') }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No targets are attached to this activity.</p>
                    @endforelse
                </div>
            </div>

            <div class="mt-8">
                <p class="crm-muted">Notes</p>
                <x-markdown-render :content="$activity->body" format="markdown" empty="No notes yet." class="mt-2 text-slate-700" />
            </div>
        </div>
    </div>
</x-app-layout>
