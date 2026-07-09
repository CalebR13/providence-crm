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
    <div class="crm-markdown-editor" data-markdown-editor-root aria-label="{{ $placeholder }}"></div>
</div>
