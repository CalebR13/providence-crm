@extends('email-unsubscribe.layout')

@section('title', 'Unsubscribe')

@section('content')
    @if ($alreadyUnsubscribed)
        <div class="icon"><x-lucide-mail-check aria-hidden="true" /></div>
        <h1>You're already unsubscribed</h1>
        <p>
            @if ($maskedEmail)
                <strong>{{ $maskedEmail }}</strong> no longer receives these emails.
            @else
                This address no longer receives these emails.
            @endif
        </p>
    @else
        <div class="icon"><x-lucide-mail-x aria-hidden="true" /></div>
        <h1>Unsubscribe from these emails?</h1>
        <p>
            @if ($maskedEmail)
                We'll stop sending email updates to <strong>{{ $maskedEmail }}</strong>.
            @else
                We'll stop sending email updates to this address.
            @endif
        </p>
        <form method="POST" action="{{ route('email.unsubscribe.store', $token) }}">
            <button type="submit">Unsubscribe</button>
        </form>
        <p class="fine">If you didn't mean to open this page, you can close it. Nothing changes until you press Unsubscribe.</p>
    @endif
@endsection
