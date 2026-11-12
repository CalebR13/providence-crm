<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Broadcasts</h2>
            <p class="mt-2 text-sm text-slate-300">Bulk email to people in Bridge.</p>
        </div>
    </x-slot>

    <div class="crm-shell space-y-4">
        @include('broadcasts._tabs', ['active' => 'templates'])

        <x-flash-message />

        @if ($template->isArchived())
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <strong>This template is archived.</strong> It is hidden when composing new broadcasts. Restore it to use it again.
            </div>
        @endif

        <div class="grid gap-6 xl:grid-cols-2">
            <div class="min-w-0 space-y-6">
                <section class="crm-panel overflow-hidden">
                    <div class="flex flex-col gap-3 border-b border-slate-200 px-6 py-5 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Template</p>
                            <h3 class="mt-2 truncate text-xl font-semibold text-slate-950">{{ $template->name }}</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                Updated {{ $template->updated_at?->diffForHumans() }}@if ($template->updater) by {{ $template->updater->name }}@endif.
                                Used by {{ trans_choice(':count broadcast|:count broadcasts', $template->broadcasts_count) }}.
                            </p>
                        </div>
                        @if ($template->isArchived())
                            <form method="POST" action="{{ route('broadcasts.templates.restore', $template) }}">
                                @csrf
                                <button type="submit" class="crm-button-secondary shrink-0 gap-2">
                                    <x-lucide-archive-restore class="h-4 w-4" />
                                    Restore
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('broadcasts.templates.archive', $template) }}" onsubmit="return confirm('Archive this template? Existing broadcasts are not affected.')">
                                @csrf
                                <button type="submit" class="crm-button-secondary shrink-0 gap-2">
                                    <x-lucide-archive class="h-4 w-4" />
                                    Archive
                                </button>
                            </form>
                        @endif
                    </div>

                    @include('broadcasts.templates._form', [
                        'template' => $template,
                        'action' => route('broadcasts.templates.update', $template),
                        'method' => 'PATCH',
                        'submitLabel' => 'Save changes',
                    ])
                </section>

                @include('broadcasts.templates._merge-tags', ['showContentSlot' => true])

                <details class="group">
                    <summary class="crm-button-secondary cursor-pointer list-none gap-2">
                        <x-lucide-sparkles class="h-4 w-4" />
                        Show the AI design brief
                    </summary>
                    <div class="mt-4">
                        @include('broadcasts.templates._llm-brief')
                    </div>
                </details>
            </div>

            <div class="min-w-0 space-y-6">
                @if (! empty($warnings))
                    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <p class="flex items-center gap-2 font-semibold">
                            <x-lucide-triangle-alert class="h-4 w-4" />
                            Check before sending
                        </p>
                        <ul class="mt-2 list-disc space-y-1 pl-6">
                            @foreach ($warnings as $warning)
                                <li>{{ $warning }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="crm-panel overflow-hidden">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-5">
                        <div>
                            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Preview</p>
                            <p class="mt-1 text-sm text-slate-500">
                                Subject: <span class="font-semibold text-slate-800">{{ $template->subject ?: '(none)' }}</span>
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Sample values fill the merge tags. Scripts and remote content other than https images are blocked.</p>
                        </div>
                        <a href="{{ route('broadcasts.templates.preview', $template) }}" target="_blank" rel="noopener" class="crm-button-secondary shrink-0 gap-2">
                            <x-lucide-eye class="h-4 w-4" />
                            Open
                        </a>
                    </div>
                    <iframe
                        sandbox
                        src="{{ route('broadcasts.templates.preview', $template) }}"
                        title="Preview of {{ $template->name }}"
                        class="block h-[720px] w-full bg-white"
                        loading="lazy"
                    ></iframe>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
