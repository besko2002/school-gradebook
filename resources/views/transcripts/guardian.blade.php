@extends('layouts.guardian')

@section('title', 'Guardian · Official Transcript')

@section('content')
    <p class="no-print"><a href="{{ route('guardian.index', ['student_id' => $selected->id]) }}">← {{ $selected->name }} · Semester cards</a></p>
    @include('transcripts.partial', ['transcript' => $transcript])
@endsection
