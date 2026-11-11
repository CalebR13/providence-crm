@extends('email-unsubscribe.layout')

@section('title', 'Test email')

@section('content')
    <div class="icon"><x-lucide-flask-conical aria-hidden="true" /></div>
    <h1>This was a test email</h1>
    <p>The unsubscribe link in a test email doesn't do anything, so nothing changed. Real recipients get their own link.</p>
@endsection
