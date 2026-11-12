<section class="crm-panel overflow-hidden" x-data="{ copied: null, async copy(value) { await navigator.clipboard.writeText(value); this.copied = value; setTimeout(() => { if (this.copied === value) this.copied = null }, 1200) } }">
    <div class="border-b border-slate-200 px-6 py-5">
        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Merge tags</p>
        <p class="mt-1 text-sm text-slate-500">Click a tag to copy it. Add a fallback for blank values with <code class="rounded bg-slate-100 px-1 text-xs">@{{ first_name | default: "friend" }}</code>.</p>
    </div>
    <ul class="divide-y divide-slate-100">
        @if ($showContentSlot ?? false)
            @php
                $contentSyntax = '{'.'{ content }'.'}';
            @endphp
            <li class="flex items-start justify-between gap-3 bg-sky-50/60 px-6 py-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-800">Message area</p>
                    <p class="text-xs text-slate-500">Where each broadcast's own message goes. Use it once, on its own inside a table cell. Leave it out for a template that is sent exactly as designed.</p>
                </div>
                <button type="button" @click="copy(@js($contentSyntax))" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-sky-200 bg-white px-2 py-1 font-mono text-xs text-slate-700 transition hover:border-sky-300 hover:bg-sky-50" title="Copy {{ $contentSyntax }}">
                    <span>{{ $contentSyntax }}</span>
                    <span x-show="copied !== @js($contentSyntax)"><x-lucide-copy class="h-3.5 w-3.5 text-slate-400" /></span>
                    <span x-show="copied === @js($contentSyntax)" x-cloak><x-lucide-check class="h-3.5 w-3.5 text-emerald-600" /></span>
                </button>
            </li>
        @endif
        @foreach (\App\Services\EmailBroadcasts\MergeTags::definitions() as $tag => $definition)
            @php
                $syntax = '{'.'{ '.$tag.' }'.'}';
            @endphp
            <li class="flex items-start justify-between gap-3 px-6 py-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-800">{{ $definition['label'] }}</p>
                    <p class="text-xs text-slate-500">{{ $definition['description'] }}</p>
                </div>
                <button type="button" @click="copy(@js($syntax))" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 font-mono text-xs text-slate-700 transition hover:border-sky-300 hover:bg-sky-50" title="Copy {{ $syntax }}">
                    <span>{{ $syntax }}</span>
                    <span x-show="copied !== @js($syntax)"><x-lucide-copy class="h-3.5 w-3.5 text-slate-400" /></span>
                    <span x-show="copied === @js($syntax)" x-cloak><x-lucide-check class="h-3.5 w-3.5 text-emerald-600" /></span>
                </button>
            </li>
        @endforeach
    </ul>
</section>
