<p>Hello {{ $invitation->name ?: 'there' }},</p>

<p>Your NW Connect account is ready. Use the link below to set your password and finish setup.</p>

<p><a href="{{ $inviteUrl }}">Set up your account</a></p>

<p>This link expires on {{ $invitation->expires_at?->toFormattedDateString() }}.</p>

<p>If the button does not work, copy and paste this URL into your browser:</p>

<p>{{ $inviteUrl }}</p>
