@extends('layouts.guardian')
@section('title', 'Guardian · Published semester card')
@section('content')
<p><a href="{{ route('guardian.index', ['student_id' => $selected->id]) }}">← {{ $selected->name }} · Semester cards</a></p>
@include('quarters.semester-content')
@endsection
