@extends('layouts.app')
@section('title', $quiz->exists ? 'Edit quiz' : 'Create quiz')
@section('content')
<header class="hero"><a class="back" href="{{ route('learning.index', $classroom) }}">← {{ $classroom->name }} · Learning</a><h1>{{ $quiz->exists ? 'Edit quiz' : 'Create quiz' }}</h1><p>Each question is worth one point. Publishing locks questions and duration.</p></header>
<form class="form" method="POST" action="{{ $quiz->exists ? route('quizzes.update', $quiz) : route('quizzes.store', $classroom) }}">
@csrf @if ($quiz->exists) @method('PUT') @endif
<section class="panel form">
    <div class="field"><label for="title">Quiz title</label><input id="title" name="title" value="{{ old('title', $quiz->title) }}" required maxlength="255"></div>
    <div class="field"><label for="duration_minutes">Duration (minutes)</label><input id="duration_minutes" type="number" name="duration_minutes" min="1" max="180" value="{{ old('duration_minutes', $quiz->duration_minutes ?? 10) }}" required></div>
</section>
<div id="questions" class="form">
@foreach (old('questions', $quiz->questions ?? [['prompt' => '', 'choices' => ['', '', '', ''], 'correct' => 0]]) as $index => $question)
<fieldset class="panel form quiz-question">
    <legend>Question {{ $index + 1 }}</legend>
    <div class="field"><label>Question text<input name="questions[{{ $index }}][prompt]" value="{{ $question['prompt'] }}" required maxlength="2000"></label></div>
    <div class="form-grid">
    @foreach ($question['choices'] as $choiceIndex => $choice)
        <div class="field"><label>Choice {{ $choiceIndex + 1 }}<input name="questions[{{ $index }}][choices][{{ $choiceIndex }}]" value="{{ $choice }}" required maxlength="1000"></label></div>
    @endforeach
    </div>
    <div class="field"><label>Correct choice<select name="questions[{{ $index }}][correct]">
        @foreach ($question['choices'] as $choiceIndex => $choice)<option value="{{ $choiceIndex }}" @selected((int) $question['correct'] === $choiceIndex)>Choice {{ $choiceIndex + 1 }}</option>@endforeach
    </select></label></div>
</fieldset>
@endforeach
</div>
<div class="actions"><button type="button" id="add-question" class="button secondary">Add question</button><button class="button">Save quiz</button></div>
</form>
<script>
document.getElementById('add-question').addEventListener('click', () => {
    const container = document.getElementById('questions');
    const index = container.children.length;
    if (index >= 100) return;
    const clone = container.firstElementChild.cloneNode(true);
    clone.querySelector('legend').textContent = 'Question ' + (index + 1);
    clone.querySelectorAll('input, select').forEach(input => {
        input.name = input.name.replace(/questions\[\d+\]/, 'questions[' + index + ']');
        if (input.tagName === 'SELECT') input.selectedIndex = 0; else input.value = '';
    });
    container.appendChild(clone);
});
</script>
@endsection
