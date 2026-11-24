@extends('layouts.app')
@section('title', 'My published reports')
@section('content')
<header class="hero"><h1>My published reports</h1><p>Only your published results are listed. Your historical grades remain in each course's gradebook.</p></header>
<section class="section"><h2>Quarter grades</h2><div class="grid">@forelse ($quarters as $publication)<article class="panel"><h3>{{ $publication->snapshot['class_name'] }} · {{ $publication->snapshot['quarter_name'] }}</h3><p>{{ $publication->snapshot['semester_name'] }}</p><a href="{{ route('quarters.report', $publication) }}">View quarter breakdown</a></article>@empty<p class="panel empty">No published quarter grades yet.</p>@endforelse</div></section>
<section class="section"><h2>Semester report cards</h2><div class="grid">@forelse ($reports as $publication)<article class="panel"><h3>{{ $publication->snapshot['class_name'] }} · {{ $publication->snapshot['semester_name'] }}</h3><a href="{{ route('semester.report', $publication) }}">View semester report card</a></article>@empty<p class="panel empty">No published semester report cards yet.</p>@endforelse</div></section>
@endsection
