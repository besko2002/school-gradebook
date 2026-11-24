@extends('layouts.app')
@section('title', $lesson->title)
@section('content')
<header class="hero"><a class="back" href="{{ route('learning.index', $lesson->classroom) }}">← {{ $lesson->classroom->name }} · Learning</a><h1>{{ $lesson->title }}</h1><span class="badge">{{ $lesson->published_at ? 'Published lesson' : 'Draft lesson' }}</span></header>
<article class="panel section">
    <div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $lesson->body }}</div>
    @if ($lesson->attachment_path)<div class="actions"><a class="button secondary" href="{{ route('lessons.download', $lesson) }}">Download {{ $lesson->attachment_name }}</a></div>@endif
</article>
@if (auth()->user()->role === 'student')
<form method="POST" action="{{ route('lessons.complete', $lesson) }}">@csrf<button class="button">Mark complete</button></form>
@else
<a class="button secondary" href="{{ route('lessons.edit', $lesson) }}">Edit lesson</a>
@endif
@endsection
