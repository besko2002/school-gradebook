@extends('layouts.app')
@section('title', 'Transfer quiz scores')
@section('content')
<header class="hero"><a class="back" href="{{ route('quizzes.review', $quiz) }}">← Quiz review</a><h1>{{ $quiz->title }} · Gradebook transfer</h1><p>Explicit teacher action only. Import released scores into a draft quarter in {{ $quiz->classroom->name }}.</p></header>
<section class="panel section"><h2>Choose a draft quarter</h2>
@if ($linked)<p>This quiz is linked to <a href="{{ route('quarters.show', $linked->quarter_gradebook_id) }}">{{ $linked->title }} · {{ $linked->quarterGradebook->quarter->name }}</a>. Reimports reuse that assessment; transferring the same quiz to another quarter is blocked.</p>@endif
@if ($books->isEmpty())<p>No draft quarters are open. <a href="{{ route('quarters.index', $quiz->classroom) }}">Open a quarter gradebook</a> first. Published quarters cannot receive imports.</p>
@else
<form class="form" method="GET" action="{{ route('quizzes.transfer.preview', $quiz) }}">
<div class="field"><label for="transfer-quarter">Draft quarter</label><select id="transfer-quarter" name="quarter_gradebook_id" required><option value="">Choose draft quarter</option>
@foreach ($books as $book)<option value="{{ $book->id }}" @selected(($preview['book']->id ?? $linked?->quarter_gradebook_id) === $book->id) @disabled($linked && $linked->quarter_gradebook_id !== $book->id)>{{ $book->quarter->name }}</option>@endforeach
</select></div><div><button class="button secondary">Preview transfer</button></div></form>
@endif
</section>
@if ($preview)
<section class="panel section">
    <h2>{{ $imported ? 'Import results' : 'Transfer preview' }} · {{ $preview['book']->quarter->name }}</h2>
    <p>Quizzes category · {{ $preview['maximum'] }} maximum points. @if ($preview['assessment'])Reuse linked assessment.@elseif ($imported)No assessment was created because no rows were eligible.@else A linked assessment will be created only after confirmation.@endif</p>
    <p>Only untouched, ungraded roster rows can be filled. Existing scores and manual changes (including manual clearing) are never overwritten. Missing or unreleased attempts stay ungraded. Preview is advisory; all checks and row decisions run again under the gradebook locks when you confirm.</p>
    @if ($imported && !$preview['assessment'])
    <p><strong>No assessment was created and the quiz is not linked to this quarter.</strong> Review each skip reason below, then release a score or adjust the roster and try again.</p>
    @endif
    <p>Import does not change category weights or publish results. Review the Quizzes weight and complete all remaining roster scores before publishing the quarter.</p>
    @php($eligible = collect($preview['rows'])->where('eligible', true)->count())
    <p class="badge {{ $imported ? 'published' : 'draft' }}">{{ $eligible }} {{ $imported ? 'imported' : 'ready to import' }} · {{ count($preview['rows']) - $eligible }} skipped</p>
    <div class="table-scroll"><table><thead><tr><th>Student</th><th>{{ $imported ? 'Score before import' : 'Current gradebook score' }}</th><th>Released quiz score</th><th>{{ $imported ? 'Outcome' : 'Planned action' }}</th></tr></thead><tbody>
    @foreach ($preview['rows'] as $row)<tr><th>{{ $row['name'] }}</th><td>{{ $row['existing_score'] === null ? 'Ungraded' : $row['existing_score'].' / '.$preview['maximum'] }}</td><td>{{ $row['released_score'] === null ? '—' : $row['released_score'].' / '.$preview['maximum'] }}</td><td>{{ $row['reason'] }}</td></tr>@endforeach
    </tbody></table></div>
    <div class="actions"><form method="POST" action="{{ route('quizzes.transfer.import', $quiz) }}">@csrf<input type="hidden" name="quarter_gradebook_id" value="{{ $preview['book']->id }}"><button class="button">{{ $imported ? 'Import again safely' : 'Confirm import' }}</button></form>
    @if ($preview['assessment'])<a class="button secondary" href="{{ route('quarters.show', $preview['book']) }}#assessment-{{ $preview['assessment']->id }}">Open draft gradebook</a>@endif</div>
</section>
@endif
@endsection
