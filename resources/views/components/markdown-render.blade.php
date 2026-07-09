@props([
    'content' => null,
    'format' => 'markdown',
    'empty' => null,
])

@php
    $markdownContent = trim((string) ($content ?? ''));
@endphp

@if ($markdownContent !== '')
    <div {{ $attributes->merge(['class' => 'crm-markdown']) }}>
        @if ($format === 'plain')
            {!! nl2br(e($markdownContent)) !!}
        @else
            {!! \Illuminate\Support\Str::markdown($markdownContent, [
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
                'renderer' => [
                    'soft_break' => '<br>',
                ],
            ]) !!}
        @endif
    </div>
@elseif ($empty)
    <p {{ $attributes->merge(['class' => 'text-slate-500']) }}>{{ $empty }}</p>
@endif
