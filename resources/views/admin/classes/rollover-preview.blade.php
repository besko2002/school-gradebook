@extends('layouts.app')

@section('title', 'Rollover preview · '.$source->name)

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.classes.show', $source) }}">← {{ $source->name }}</a>
        <h1>Term rollover preview</h1>
        <p>Nothing changes until you confirm. Source memberships stay as completed history; only active students are rolled forward.</p>
    </header>

    @if ($preview['reason'])
        <div class="alert error" role="alert"><strong>This rollover cannot be confirmed.</strong> {{ $preview['reason'] }}</div>
    @endif

    <div class="split">
        <section class="section panel" aria-labelledby="rollover-summary">
            <div class="section-heading"><h2 id="rollover-summary">Classes</h2></div>
            <dl class="detail-list">
                <div><dt>Source</dt><dd>{{ $preview['source']->name }} · {{ $preview['source']->code }}</dd></div>
                <div><dt>Source term</dt><dd>{{ $preview['source']->academicSemester?->name ?? $preview['source']->semester }}</dd></div>
                <div><dt>Destination</dt><dd>{{ $preview['target']->name }} · {{ $preview['target']->code }}</dd></div>
                <div><dt>Destination term</dt><dd>{{ $preview['target']->academicSemester?->name ?? $preview['target']->semester }}</dd></div>
                <div><dt>Eligible students</dt><dd class="number">{{ $preview['eligible'] }}</dd></div>
                <div><dt>Skipped rows</dt><dd class="number">{{ $preview['blocked_rows'] }}</dd></div>
            </dl>
        </section>

        <section class="section panel" aria-labelledby="rollover-history">
            <div class="section-heading"><h2 id="rollover-history">Preserved history</h2></div>
            <p class="muted">Published quarter and semester snapshots remain unchanged and readable by students and linked guardians. Rollover never copies grades into the destination.</p>
            <dl class="detail-list">
                <div><dt>Published quarter results</dt><dd class="number">{{ $preview['preserved']['quarter_publications'] }}</dd></div>
                <div><dt>Published semester cards</dt><dd class="number">{{ $preview['preserved']['semester_publications'] }}</dd></div>
            </dl>
        </section>
    </div>

    <section class="section panel" aria-labelledby="rollover-rows">
        <div class="section-heading"><h2 id="rollover-rows">Student rows</h2></div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Student</th>
                        <th scope="col">Source status</th>
                        <th scope="col">Destination status</th>
                        <th scope="col">Plan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($preview['rows'] as $row)
                        <tr>
                            <th scope="row">{{ $row['student']->name }}<br><small class="number">{{ $row['student']->student_number ?? $row['student']->email }}</small></th>
                            <td>{{ ucfirst($row['source_enrollment']->status) }}</td>
                            <td>{{ $row['target_enrollment'] ? ucfirst($row['target_enrollment']->status) : 'Not enrolled' }}</td>
                            <td>
                                @if ($row['planned'] === 'blocked')
                                    <span class="badge pending">Skipped</span>
                                @elseif ($row['planned'] === 'complete_source')
                                    <span class="badge active">Complete source</span>
                                @else
                                    <span class="badge">Roll forward</span>
                                @endif
                                <br><small>{{ $row['message'] }}</small>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted">No active source students are available to roll over.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($preview['ok'] && $preview['eligible'] > 0)
        <form class="section" method="POST" action="{{ route('admin.classes.rollover', $source) }}">
            @csrf
            <input type="hidden" name="target_class_id" value="{{ $preview['target']->id }}">
            <button class="button">Confirm rollover</button>
            <a class="button secondary" href="{{ route('admin.classes.show', $source) }}">Cancel</a>
            @if ($preview['blocked_rows'] > 0)
                <small class="muted">{{ $preview['blocked_rows'] }} row(s) with inactive destination history will be skipped.</small>
            @endif
        </form>
    @else
        <div class="section actions">
            <a class="button secondary" href="{{ route('admin.classes.show', $source) }}">Back to class</a>
        </div>
    @endif
@endsection
