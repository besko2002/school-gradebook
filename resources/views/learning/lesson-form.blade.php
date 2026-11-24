@extends('layouts.app')
@section('title', $lesson->exists ? 'Edit lesson' : 'Create lesson')
@section('content')
<header class="hero"><a class="back" href="{{ route('learning.index', $classroom) }}">← {{ $classroom->name }} · Learning</a><h1>{{ $lesson->exists ? 'Edit lesson' : 'Create lesson' }}</h1><p>Write plain-text learning content and optionally attach a private material.</p></header>
<section class="panel">
<form class="form" method="POST" enctype="multipart/form-data" action="{{ $lesson->exists ? route('lessons.update', $lesson) : route('lessons.store', $classroom) }}">
    @csrf @if ($lesson->exists) @method('PUT') @endif
    <div class="field"><label for="title">Lesson title</label><input id="title" name="title" value="{{ old('title', $lesson->title) }}" required maxlength="255"></div>
    <div class="field"><label for="body">Lesson content</label><textarea id="body" name="body" rows="12" required>{{ old('body', $lesson->body) }}</textarea></div>
    <div class="field"><label for="attachment">Attachment (optional)</label><input id="attachment" type="file" name="attachment" accept=".pdf,.txt,.png,.jpg,.jpeg"><small>PDF, text, PNG or JPEG; maximum 10 MB. {{ $lesson->attachment_name ? 'Replacing: '.$lesson->attachment_name : '' }}</small></div>
    <div><button class="button">Save lesson</button></div>
</form>
</section>
@endsection
