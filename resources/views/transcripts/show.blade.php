@extends('layouts.app')

@section('title', 'Official Transcript · '.$transcript['term']['semester_name'])

@section('content')
    <p class="no-print"><a class="back" href="{{ $backUrl }}">← {{ $backLabel }}</a></p>
    @include('transcripts.partial', ['transcript' => $transcript])
@endsection
