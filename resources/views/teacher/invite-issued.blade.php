@extends('layouts.app')

@section('title', 'Course invite link issued')

@section('content')
    <header class="hero">
        <h1>Course invite link issued</h1>
        <p>{{ $classroom->name }} · {{ $classroom->code }} · {{ $classroom->semester }}</p>
    </header>

    <section class="activation-callout" aria-labelledby="one-time-invite">
        <div class="activation-callout-head">
            <span class="activation-badge">One-time invite link</span>
            <strong id="one-time-invite">{{ $classroom->name }}</strong>
        </div>
        <p>
            Share this invite link directly with the student. It expires in 7 days and replaces any previous active invite for this class.
            <strong>The raw token is not stored in the database or session</strong> — copy it now before leaving this page.
        </p>
        <div class="field">
            <label for="invite-url">Course invite link</label>
            <input id="invite-url" type="url" value="{{ $inviteUrl }}" readonly onclick="this.select()">
        </div>
        <p class="muted">Expires {{ $invite->expires_at->toIso8601String() }}.</p>
    </section>

    <div class="actions">
        <a class="button secondary" href="{{ route('teacher.classes.show', $classroom) }}">Back to {{ $classroom->name }}</a>
    </div>
@endsection
