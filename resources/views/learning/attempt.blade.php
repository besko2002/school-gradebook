@extends('layouts.app')
@section('title', $attempt->quiz->title)
@section('content')
<header class="hero"><a class="back" href="{{ route('learning.index', $attempt->quiz->classroom) }}">← Class learning</a><h1>{{ $attempt->quiz->title }}</h1>
@if ($attempt->submitted_at)
    <p>Quiz submitted.</p>
@else
    <p>Deadline: {{ $attempt->deadline_at->toIso8601String() }} · <strong id="time-left" role="timer"></strong></p>
@endif
</header>
@if ($attempt->submitted_at)
    <section class="panel">
    @if ($attempt->released_at)<h2>Your score: {{ $attempt->score }} / {{ count($attempt->quiz->questions) }}</h2>
    @else<p>Your result is waiting for teacher release.</p>@endif
    </section>
@else
<p class="alert info">Save regularly. At the deadline, only answers already saved on the server count. Refreshing never restarts the timer.</p>
<form class="form" method="POST" action="{{ route('attempts.save', $attempt) }}" id="attempt-form">
    @csrf
    @foreach ($questions as $index => $question)
        <fieldset class="panel form"><legend>Question {{ $index + 1 }}</legend><h2>{{ $question['prompt'] }}</h2>
        @foreach ($question['choices'] as $choiceIndex => $choice)
            <label class="checkbox-row"><input type="radio" name="answers[{{ $index }}]" value="{{ $choiceIndex }}" @checked(isset($attempt->answers[$index]) && (int) $attempt->answers[$index] === $choiceIndex)> {{ $choice }}</label>
        @endforeach
        </fieldset>
    @endforeach
    <div class="actions"><button class="button secondary">Save answers</button><button class="button" formaction="{{ route('attempts.submit', $attempt) }}">Submit quiz</button></div>
</form>
<script>
const deadline = {{ $attempt->deadline_at->getTimestampMs() }};
// Use the server's clock as the baseline; browser clock changes do not extend time.
const initialRemaining = Math.max(0, deadline - {{ now()->getTimestampMs() }});
const started = performance.now();
const tick = () => {
    const remaining = Math.max(0, Math.ceil((initialRemaining - (performance.now() - started)) / 1000));
    document.getElementById('time-left').textContent = Math.floor(remaining / 60) + ':' + String(remaining % 60).padStart(2, '0');
    if (!remaining) {
        document.querySelectorAll('#attempt-form button').forEach(button => button.disabled = true);
        window.location.reload();
    }
};
tick(); setInterval(tick, 1000);
</script>
@endif
@endsection
