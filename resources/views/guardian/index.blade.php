@extends('layouts.guardian')
@section('title', 'Guardian semester reports')
@section('content')
<header class="hero"><h1>{{ $selected ? $selected->name.' · Published semester cards' : 'Guardian reports' }}</h1><p>Read-only access. Draft grades, quarter-only results, lessons, and quiz attempts are not available in this portal.</p></header>
<section class="section grid">
@forelse ($reports as $report)<article class="panel"><span class="badge published">Published semester</span><h2 style="margin-top:.7rem">{{ $report->snapshot['class_name'] }}</h2><p>{{ $report->snapshot['semester_name'] }} · {{ $report->snapshot['school_year'] }}</p><a class="button secondary" href="{{ route('guardian.report', [$selected, $report]) }}">View published report card</a></article>
@empty<p class="panel empty">{{ $selected ? 'No published semester report cards for this student.' : 'No students are actively linked. Contact the school.' }}</p>@endforelse
</section>
@endsection
