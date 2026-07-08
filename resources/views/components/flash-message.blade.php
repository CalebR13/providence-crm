@props(['status' => session('status')])

<x-toast-message :message="$status" {{ $attributes }} />
