@props([
    'id',
    'name' => 'body',
    'value' => '',
    'required' => false,
    'autofocus' => false,
    'rows' => 5,
    'placeholder' => 'Write notes...',
    // Email mode adds headings, numbered lists, pictures and a merge tag menu.
    'email' => false,
    'imageUploadUrl' => null,
])

@php($editorRows = max(3, (int) $rows))
@php($editorBodyMinHeight = ($editorRows * 1.5) + 1.5)

<div
    class="mt-2"
    data-markdown-editor
    data-placeholder="{{ $placeholder }}"
    @if ($email && $imageUploadUrl) data-markdown-image-upload-url="{{ $imageUploadUrl }}" @endif
    style="--crm-markdown-editor-body-min-height: {{ $editorBodyMinHeight }}rem;"
>
    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        class="crm-textarea crm-markdown-editor-textarea"
        data-markdown-editor-required="{{ $required ? 'true' : 'false' }}"
        @if ($autofocus) autofocus @endif
    >{{ $value }}</textarea>
    <div class="crm-markdown-editor" data-markdown-editor-shell>
        <div class="crm-markdown-editor-toolbar" data-markdown-editor-toolbar aria-label="Formatting toolbar">
            @if ($email)
                <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="heading-1" aria-label="Heading 1" aria-pressed="false" title="Heading 1">
                    <x-lucide-heading-1 class="h-6 w-6" />
                </button>
                <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="heading-2" aria-label="Heading 2" aria-pressed="false" title="Heading 2">
                    <x-lucide-heading-2 class="h-6 w-6" />
                </button>
                <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="heading-3" aria-label="Heading 3" aria-pressed="false" title="Heading 3">
                    <x-lucide-heading-3 class="h-6 w-6" />
                </button>
                <span class="crm-markdown-editor-toolbar-divider" aria-hidden="true"></span>
            @endif
            <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="bold" aria-label="Bold" aria-pressed="false" title="Bold">
                <x-lucide-bold class="h-6 w-6" />
            </button>
            <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="italic" aria-label="Italic" aria-pressed="false" title="Italic">
                <x-lucide-italic class="h-6 w-6" />
            </button>
            <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="strikethrough" aria-label="Strikethrough" aria-pressed="false" title="Strikethrough">
                <x-lucide-strikethrough class="h-6 w-6" />
            </button>
            <span class="crm-markdown-editor-toolbar-divider" aria-hidden="true"></span>
            <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="bullet-list" aria-label="Bulleted list" aria-pressed="false" title="Bulleted list">
                <x-lucide-list class="h-6 w-6" />
            </button>
            @if ($email)
                <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="ordered-list" aria-label="Numbered list" aria-pressed="false" title="Numbered list">
                    <x-lucide-list-ordered class="h-6 w-6" />
                </button>
            @endif
            <span class="crm-markdown-editor-toolbar-divider" aria-hidden="true"></span>
            <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="link" aria-label="Link" aria-pressed="false" title="Link" hidden>
                <x-lucide-link class="h-6 w-6" />
            </button>
            @if ($email && $imageUploadUrl)
                <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="image" aria-label="Add picture" title="Add picture">
                    <x-lucide-image-plus class="h-6 w-6" data-markdown-image-idle />
                    <x-lucide-loader-circle class="hidden h-6 w-6 animate-spin" data-markdown-image-busy />
                </button>
                <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" class="hidden" tabindex="-1" aria-hidden="true" data-markdown-image-input>
            @endif
            @if ($email)
                <div class="relative ml-auto" data-markdown-merge-tags>
                    <button type="button" class="crm-markdown-editor-toolbar-button w-auto gap-1.5 px-2 text-xs font-semibold" data-markdown-command="merge-tags" aria-haspopup="menu" aria-expanded="false" title="Insert merge tag">
                        <x-lucide-braces class="h-6 w-6" />
                        <span>Merge tag</span>
                    </button>
                    <div class="absolute right-0 top-full z-50 mt-1 hidden max-h-72 w-64 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-xl shadow-slate-950/15" role="menu" data-markdown-merge-menu>
                        @foreach (\App\Services\EmailBroadcasts\MergeTags::definitions() as $tag => $definition)
                            @php($syntax = '{'.'{ '.$tag.' }'.'}')
                            <button type="button" role="menuitem" class="flex w-full flex-col items-start rounded-lg px-3 py-2 text-left hover:bg-sky-50 focus-visible:bg-sky-50 focus-visible:outline-none" data-merge-tag="{{ $syntax }}">
                                <span class="text-sm font-semibold text-slate-800">{{ $definition['label'] }}</span>
                                <span class="font-mono text-xs text-slate-500">{{ $syntax }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
        <p class="hidden border-b border-rose-200 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700" role="alert" data-markdown-editor-error></p>
        <div data-markdown-editor-root aria-label="{{ $placeholder }}"></div>
    </div>
</div>
