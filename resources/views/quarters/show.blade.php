@extends('layouts.app')
@section('title', $book->quarter->name.' · Gradebook')
@section('content')
@php($published = $book->publication !== null)
<header class="hero with-action"><div><a class="back" href="{{ route('quarters.index', $book->classroom) }}">← Quarter gradebooks</a><h1>{{ $book->classroom->name }} · {{ $book->quarter->name }}</h1><p>{{ $published ? 'Published snapshot — read only. Original results stay immutable; corrections append revisions.' : 'Draft — students cannot see these scores' }}</p></div>
<div class="actions">@if ($published)<a class="button secondary" href="{{ route('publication.corrections.show', $book->publication) }}">Correct a result</a><a class="button" href="{{ route('quarters.report', $book->publication) }}">Published breakdown</a>@endif</div></header>
@unless ($published)
<section class="panel section"><h2>Category weights</h2><p class="muted">Whole-number percentages must total 100. A positive-weight category needs at least one assessment. Empty zero-weight categories contribute zero. All recorded assessment scores are required, even in a zero-weight category.</p>
<form class="form" method="POST" action="{{ route('quarters.weights', $book) }}">@csrf<div class="form-grid">@foreach (\App\Models\Assessment::CATEGORIES as $key => $label)
<div class="field"><label for="weight-{{ $key }}">{{ $label }} weight (%)</label><input id="weight-{{ $key }}" type="number" min="0" max="100" name="weights[{{ $key }}]" value="{{ $book->weights[$key] }}" required></div>
@endforeach</div><div><button class="button">Save weights</button></div></form></section>
<div class="split">
<section class="panel section"><h2>Create quarter assessment</h2><form class="form" method="POST" action="{{ route('quarters.assessments', $book) }}">@csrf
<div class="field"><label for="title">Assessment title</label><input id="title" name="title" required maxlength="255"></div>
<div class="field"><label for="max_score">Maximum points</label><input id="max_score" name="max_score" type="number" min="1" max="1000000" value="100" required></div>
<div class="field"><label for="category">Category</label><select id="category" name="category">@foreach (\App\Models\Assessment::CATEGORIES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
<div><button class="button">Create assessment</button></div></form></section>
<section class="panel section"><h2>Quarter roster</h2><p>{{ count($book->roster) }} students. Sync before publication if enrollment changed. This removes departed students from draft assessments and adds blank scores for newcomers; existing remaining-student scores are retained.</p>
<form method="POST" action="{{ route('quarters.roster', $book) }}">@csrf<button class="button secondary">Sync draft roster</button></form></section>
</div>
@endunless
@foreach ($book->assessments as $assessment)
<section class="panel section" id="assessment-{{ $assessment->id }}"><h2>{{ $assessment->title }}</h2><p>{{ \App\Models\Assessment::CATEGORIES[$assessment->category] }} · {{ $assessment->max_score }} points</p>
@if ($assessment->source_quiz_id)<p class="muted">Transferred from <a href="{{ route('quizzes.review', $assessment->source_quiz_id) }}">quiz #{{ $assessment->source_quiz_id }}</a>. Category and maximum are linked to the quiz; manual score edits are preserved on reimport.</p>@endif
@unless ($published)
<details class="section"><summary>Edit assessment details</summary><form class="form" method="POST" action="{{ route('quarters.assessments.update', $assessment) }}">@csrf @method('PUT')
<div class="field"><label>Title<input name="title" value="{{ $assessment->title }}" required maxlength="255"></label></div>
<div class="field"><label>Maximum points<input name="max_score" type="number" min="1" max="1000000" value="{{ $assessment->max_score }}" required @readonly($assessment->source_quiz_id)></label></div>
@if ($assessment->source_quiz_id)<input type="hidden" name="category" value="quiz"><p>Category: Quizzes (linked to source quiz)</p>
@else<div class="field"><label>Category<select name="category">@foreach (\App\Models\Assessment::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected($assessment->category === $key)>{{ $label }}</option>@endforeach</select></label></div>@endif
<div><button class="button secondary">Update assessment</button></div></form></details>
@endunless
<form method="POST" action="{{ route('quarters.scores', $assessment) }}">@csrf
<div class="table-scroll"><table><thead><tr><th>Student</th><th>Score</th></tr></thead><tbody>
@foreach ($assessment->grades as $grade)<tr><td>{{ $grade->student->name }}</td><td>@if ($published){{ $grade->score }} / {{ $assessment->max_score }}@else<input type="hidden" name="grades[{{ $loop->index }}][student_id]" value="{{ $grade->student_id }}"><input class="score-input" aria-label="Score for {{ $grade->student->name }}" name="grades[{{ $loop->index }}][score]" type="number" min="0" max="{{ $assessment->max_score }}" value="{{ $grade->score }}">@endif</td></tr>@endforeach
</tbody></table></div>@unless ($published)<div class="actions"><button class="button">Save scores</button></div>@endunless</form></section>
@endforeach
<section class="panel section"><h2>{{ $published ? 'Published calculations' : 'Calculation preview (not published)' }}</h2><p>Category contribution = earned ÷ possible × weight. Zero counts as graded; blank scores block publication. Calculation uses 16 decimal places; only the final total is rounded half-up to two decimals. Displayed category values are rounded for readability.</p>
@foreach ($results as $result)<h3>{{ $result['name'] }} · {{ $result['grade'] }}%</h3>@include('quarters.breakdown', ['result' => $result])@endforeach
</section>
@unless ($published)<form method="POST" action="{{ route('quarters.publish', $book) }}">@csrf<button class="button">Publish quarter</button></form>@endunless
@endsection
