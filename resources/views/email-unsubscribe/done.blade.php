@extends('email-unsubscribe.layout')

@section('title', 'Unsubscribed')

@section('content')
    <div class="icon"><x-lucide-circle-check aria-hidden="true" /></div>
    <h1>You're unsubscribed</h1>
    <p>
        @if ($maskedEmail)
            <strong>{{ $maskedEmail }}</strong> won't receive these emails anymore.
        @else
            This address won't receive these emails anymore.
        @endif
    </p>
    <p class="fine">Unsubscribed by mistake? Reply to any email from us and we'll add you back.</p>
@endsection
