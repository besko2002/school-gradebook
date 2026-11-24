@extends('layouts.app')
@section('title', 'Published quarter result')
@section('content')
<header class="hero"><h1>{{ $snapshot['class_name'] }} · {{ $snapshot['quarter_name'] }}</h1><p>{{ $snapshot['semester_name'] }} · {{ $snapshot['school_year'] }} · Published {{ $publication->published_at->toIso8601String() }} by user #{{ $publication->published_by }}</p><span class="badge published">Immutable published quarter</span></header>
<section class="panel section"><h2>Calculation policy</h2><p>{{ $snapshot['policy']['formula'] }}. {{ $snapshot['policy']['empty_categories'] }} {{ $snapshot['policy']['missing'] }} {{ $snapshot['policy']['precision'] }}</p><p>Category values below are rounded for display; the total is calculated before those display-rounding steps.</p></section>
@foreach ($results as $result)<section class="panel section"><h2>{{ $result['name'] }} · Quarter grade: {{ $result['grade'] }}%</h2>@include('quarters.breakdown', ['result' => $result])</section>@endforeach
@endsection
