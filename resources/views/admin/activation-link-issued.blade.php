@extends('layouts.app')

@section('title', $heading)

@section('content')
    <header class="hero">
        <h1>{{ $heading }}</h1>
        <p>{{ $account->name }} · {{ $account->email }}@if ($account->student_number) · {{ $account->student_number }} @endif</p>
    </header>

    <section class="activation-callout" aria-labelledby="one-time-activation">
        <div class="activation-callout-head">
            <span class="activation-badge">One-time activation link</span>
            <strong id="one-time-activation">{{ $account->name }}</strong>
        </div>
        <p>{{ $summary }}</p>
        <p>
            Share this link directly and securely with the account holder. It expires in 48 hours and works once.
            <strong>No email has been sent</strong>, and the raw link is not stored in the database or session — copy it now.
        </p>
        <div class="field">
            <label for="activation-url">Activation link</label>
            <input id="activation-url" type="text" value="{{ $activationUrl }}" readonly onclick="this.select()">
        </div>
        @if ($account->activation_expires_at)
            <p class="muted">Expires {{ $account->activation_expires_at->toIso8601String() }}.</p>
        @endif
    </section>

    <div class="actions">
        <a class="button secondary" href="{{ $backUrl }}">{{ $backLabel }}</a>
    </div>
@endsection
