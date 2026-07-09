@props([
    'id',
    'name' => 'body',
    'value' => '',
    'required' => false,
    'autofocus' => false,
    'rows' => 5,
    'placeholder' => 'Write notes...',
])

@php($editorRows = max(3, (int) $rows))
@php($editorBodyMinHeight = ($editorRows * 1.5) + 1.5)

<div class="mt-2" data-markdown-editor data-placeholder="{{ $placeholder }}" style="--crm-markdown-editor-body-min-height: {{ $editorBodyMinHeight }}rem;">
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
            <span class="crm-markdown-editor-toolbar-divider" aria-hidden="true"></span>
            <button type="button" class="crm-markdown-editor-toolbar-button" data-markdown-command="link" aria-label="Link" aria-pressed="false" title="Link" hidden>
                <x-lucide-link class="h-6 w-6" />
            </button>
        </div>
        <div data-markdown-editor-root aria-label="{{ $placeholder }}"></div>
    </div>
</div>
