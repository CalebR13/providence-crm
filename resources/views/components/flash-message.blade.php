@props(['status' => session('status')])

<x-toast-message :message="$status" {{ $attributes->merge(['class' => 'crm-print-exclude']) }} />
