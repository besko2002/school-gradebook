@extends('layouts.app')
@section('title', $classroom->name.' · Quarter gradebooks')
@section('content')
<header class="hero"><a class="back" href="{{ route('teacher.classes.show', $classroom) }}">← Class workspace / historical grades</a><h1>{{ $classroom->name }}</h1><p>Quarter gradebooks · {{ $classroom->semester }}</p></header>
<section class="panel section">
    <h2>Select a quarter</h2>
    @if ($classroom->semester_id && $quarters->isNotEmpty())
    <form class="form" method="POST" action="{{ route('quarters.open', $classroom) }}">@csrf
        <div class="field"><label for="quarter_id">Quarter</label><select id="quarter_id" name="quarter_id">@foreach ($quarters as $quarter)<option value="{{ $quarter->id }}">{{ $quarter->name }}</option>@endforeach</select></div>
        <div><button class="button">Open quarter</button></div>
    </form>
    @else<p>Ask an administrator to assign a semester and configure its quarters. Historical grades remain available.</p>@endif
</section>
<section class="section grid">
@foreach ($books as $book)
    <article class="panel"><h2>{{ $book->quarter->name }}</h2><span class="badge {{ $book->publication ? 'published' : 'draft' }}">{{ $book->publication ? 'Published' : 'Draft' }}</span><div class="actions"><a href="{{ route('quarters.show', $book) }}">Open gradebook</a>@if ($book->publication)<a href="{{ route('quarters.report', $book->publication) }}">Published breakdown</a>@endif</div></article>
@endforeach
</section>
<section class="panel section"><h2>Semester report card</h2><p>Every configured semester quarter must be published with the same student roster. The card averages unrounded quarter totals equally, then rounds half-up to two decimals.</p>
    <form method="POST" action="{{ route('semester.publish', $classroom) }}">@csrf<button class="button">Publish semester report card</button></form>
    @foreach ($reports as $report)<div class="actions"><a href="{{ route('semester.report', $report) }}">{{ $report->snapshot['semester_name'] }} · Published {{ $report->published_at->toDateString() }}</a></div>@endforeach
</section>
@endsection
