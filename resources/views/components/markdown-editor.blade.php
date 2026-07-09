@props([
    'id',
    'name' => 'body',
    'value' => '',
    'required' => false,
    'autofocus' => false,
    'rows' => 5,
    'placeholder' => 'Write notes...',
])

<div class="mt-2" data-markdown-editor data-placeholder="{{ $placeholder }}">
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
