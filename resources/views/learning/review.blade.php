@extends('layouts.app')
@section('title', $quiz->title.' · Attempts')
@section('content')
<header class="hero"><a class="back" href="{{ route('learning.index', $quiz->classroom) }}">← Class learning</a><h1>{{ $quiz->title }}</h1><p>Review attempts and release each result. Quiz release does not publish gradebook assessments.</p></header>
@if ($quiz->published_at)<div class="actions section"><a class="button" href="{{ route('quizzes.transfer.preview', $quiz) }}">Transfer released scores</a></div>@endif
<section class="section table-scroll"><table>
<thead><tr><th>Student</th><th>Status</th><th>Score</th><th>Result</th></tr></thead>
<tbody>@forelse ($attempts as $attempt)
<tr><td>{{ $attempt->student->name }}</td><td>{{ $attempt->submitted_at ? 'Submitted' : 'In progress' }}</td><td>{{ $attempt->submitted_at ? $attempt->score.' / '.count($quiz->questions) : '—' }}</td><td>
@if ($attempt->released_at)<span class="badge published">Released</span>
@elseif ($attempt->submitted_at)<form method="POST" action="{{ route('attempts.release', $attempt) }}">@csrf<button class="button">Release result</button></form>
@else Waiting for submission @endif
</td></tr>
@empty<tr><td colspan="4">No attempts yet.</td></tr>@endforelse</tbody>
</table></section>
@foreach ($attempts->whereNotNull('submitted_at') as $attempt)
<details class="panel section"><summary>{{ $attempt->student->name }} · Answer review</summary>
@foreach ($quiz->questions as $index => $question)
    <p><strong>{{ $question['prompt'] }}</strong><br>Student answer: {{ isset($attempt->answers[$index]) ? $question['choices'][(int) $attempt->answers[$index]] : 'Not answered' }}<br>Correct answer: {{ $question['choices'][(int) $question['correct']] }}</p>
@endforeach
</details>
@endforeach
@endsection
