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

        <section class="crm-panel overflow-hidden">
            <div class="flex flex-col gap-4 border-b border-slate-200 px-6 py-5 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Templates</p>
                    <h3 class="mt-2 text-xl font-semibold text-slate-950">Email templates</h3>
                    <p class="mt-1 max-w-2xl text-sm text-slate-500">Designed HTML emails shared by everyone who sends broadcasts. Archived templates are kept for history and hidden when composing.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach (['active' => 'Active', 'archived' => 'Archived'] as $value => $label)
                        <a
                            href="{{ route('broadcasts.templates.index', $value === 'active' ? [] : ['status' => $value]) }}"
                            class="crm-chip h-9 border transition hover:border-sky-300 hover:bg-sky-50 {{ $status === $value ? 'border-sky-200 bg-sky-50 text-sky-700' : '' }}"
                            aria-pressed="{{ $status === $value ? 'true' : 'false' }}"
                        >{{ $label }}</a>
                    @endforeach
                    <a href="{{ route('broadcasts.templates.create') }}" class="crm-button-primary gap-2">
                        <x-lucide-plus class="h-4 w-4" />
                        New template
                    </a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Template</th>
                            <th class="px-6 py-3">Subject</th>
                            <th class="px-6 py-3">Broadcasts</th>
                            <th class="px-6 py-3">Updated</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($templates as $template)
                            <tr class="hover:bg-slate-50">
                                <td class="px-6 py-4">
                                    <a href="{{ route('broadcasts.templates.edit', $template) }}" class="font-semibold text-slate-900 hover:text-sky-700">{{ $template->name }}</a>
                                    @if ($template->isArchived())
                                        <span class="ml-2 inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">Archived</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-slate-600">{{ $template->subject ?: '—' }}</td>
                                <td class="px-6 py-4 text-slate-600">{{ number_format($template->broadcasts_count) }}</td>
                                <td class="px-6 py-4 text-slate-600">
                                    <span title="{{ $template->updated_at?->toDayDateTimeString() }}">{{ $template->updated_at?->diffForHumans() }}</span>
                                    @if ($template->updater)
                                        <span class="block text-xs text-slate-500">by {{ $template->updater->name }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-8 text-center text-slate-500">
                                    {{ $status === 'archived' ? 'No archived templates.' : 'No templates yet. Create one to start sending broadcasts.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($templates->hasPages())
                <div class="border-t border-slate-200 px-6 py-4">
                    {{ $templates->links() }}
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
