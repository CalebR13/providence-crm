{{-- Errors that don't belong to a form field (send requirements, test transport, state). --}}
@php
    $fieldKeys = $fieldKeys ?? ['name', 'email_template_id', 'subject', 'preheader'];
    $generalErrors = collect($errors->getMessages())->except($fieldKeys)->flatten()->filter()->values();
@endphp
@if ($generalErrors->isNotEmpty())
    <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900" role="alert">
        <p class="flex items-center gap-2 font-semibold">
            <x-lucide-circle-alert class="h-4 w-4" />
            Something needs attention
        </p>
        <ul class="mt-2 list-disc space-y-1 pl-6">
            @foreach ($generalErrors as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
