@extends('layouts.auth')

@section('title', $verified ? 'Verified Transcript · '.$code : 'Transcript Verification Not Found')

@section('content')
    <p class="auth-kicker">Official Transcript Verification</p>

    @if ($verified)
        <h1>Record verified</h1>
        <p class="muted">
            This cryptographic verification record matches an official, immutable set of published semester report cards.
        </p>

        <div class="alert success" role="status">
            <strong>Authentic transcript proof</strong> · Code <span class="number">{{ $metadata['code'] }}</span>
        </div>

        <dl class="detail-list" style="margin-top:1rem;">
            <div>
                <dt>Student initials</dt>
                <dd><strong>{{ $metadata['student_initials'] }}</strong></dd>
            </div>
            <div>
                <dt>Student ID (masked)</dt>
                <dd class="number">{{ $metadata['student_number_masked'] }}</dd>
            </div>
            <div>
                <dt>Academic term</dt>
                <dd>{{ $metadata['term'] }}@if ($metadata['school_year']) · {{ $metadata['school_year'] }} @endif</dd>
            </div>
            <div>
                <dt>Courses &amp; credits</dt>
                <dd class="number">{{ $metadata['course_count'] }} course(s) · {{ $metadata['total_credits'] }} credits</dd>
            </div>
            <div>
                <dt>Weighted GPA</dt>
                <dd class="number"><strong>{{ $metadata['gpa'] ?? '—' }}</strong>@if ($metadata['standing']) · {{ $metadata['standing'] }} @endif</dd>
            </div>
            <div>
                <dt>Issued at</dt>
                <dd class="number">{{ $metadata['issued_at'] }}</dd>
            </div>
            <div>
                <dt>SHA-256 proof</dt>
                <dd style="word-break:break-all;"><code class="number">{{ $metadata['digest'] }}</code></dd>
            </div>
        </dl>

        <p class="auth-note muted">
            To protect student privacy, public verification displays only student initials, masked ID, term, credit totals, GPA, and cryptographic publication proof.
        </p>
    @else
        <h1>Verification not found</h1>
        <div class="alert error" role="alert">
            No official transcript verification record matches code <strong class="number">{{ $code }}</strong>.
        </div>
        <p class="muted">
            Double-check the code printed on the official transcript or ask the school registrar to reissue a verified transcript.
        </p>
    @endif
@endsection
