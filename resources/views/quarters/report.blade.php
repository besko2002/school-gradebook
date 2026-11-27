@extends('layouts.app')
@section('title', 'Published quarter result')
@section('content')
    <header class="hero">
        <h1>{{ $snapshot['class_name'] }} · {{ $snapshot['quarter_name'] }}</h1>
        <p>
            {{ $snapshot['semester_name'] }} · {{ $snapshot['school_year'] }} ·
            Published <time datetime="{{ $publication->published_at->toIso8601String() }}">{{ $publication->published_at->toFormattedDateString() }}</time>
        </p>
    </header>
    @foreach ($results as $result)
        <section class="panel section">
            <h2>{{ $result['name'] }} · Quarter grade: {{ $result['grade'] }}%</h2>
            @if (!empty($result['correction']))
                <p class="muted">Corrected {{ \Illuminate\Support\Carbon::parse($result['correction']['corrected_at'])->toFormattedDateString() }} · revision #{{ $result['correction']['revision'] }}. The original published snapshot is preserved; the correction reason is available to authorized staff only.</p>
            @endif
            <p class="muted">Each category counts toward the quarter grade according to its weight. The total uses the category values before rounding.</p>
            @include('quarters.breakdown', ['result' => $result])
        </section>
    @endforeach
@endsection
