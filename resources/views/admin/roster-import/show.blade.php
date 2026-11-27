@extends('layouts.app')

@section('title', 'Roster import · '.$batch->original_name)

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.roster-import.index') }}">← Roster import</a>
        <h1>{{ $batch->original_name }}</h1>
        <p>
            Uploaded {{ $batch->created_at->toDayDateTimeString() }} ·
            {{ $batch->total_rows }} row(s) ·
            {{ $batch->valid_rows }} importable ·
            {{ $batch->error_rows }} with errors
        </p>
        <div class="actions">
            @if ($batch->status === 'committed')
                <span class="badge active">Committed {{ $batch->committed_at?->toDayDateTimeString() }}</span>
            @else
                <span class="badge pending">Preview only — nothing written</span>
            @endif
        </div>
    </header>

    @if (session('same_file_notice'))
        <div class="alert info" role="status">{{ session('same_file_notice') }}</div>
    @endif

    @if ($batch->status === 'previewed')
        @if ($batch->error_rows > 0)
            <div class="alert error" role="alert">
                <strong>{{ $batch->error_rows }} row(s) need attention.</strong>
                Fix the CSV and upload a fresh preview. Confirmation stays blocked until every row is valid.
            </div>
        @else
            <div class="alert info" role="status">
                Every row passed validation. Confirming now creates missing accounts and enrollments in one transaction.
                Existing data is never overwritten. If anything changed since this preview, confirmation is blocked and nothing is saved.
            </div>
        @endif
        <form method="POST" action="{{ route('admin.roster-import.confirm', $batch) }}" class="section">
            @csrf
            <button class="button" @disabled($batch->error_rows > 0)>Confirm import</button>
            <a class="button secondary" href="{{ route('admin.roster-import.index') }}">Cancel preview</a>
        </form>
    @endif

    @if ($tokens)
        <section class="section" aria-labelledby="activation-links">
            <div class="section-heading"><h2 id="activation-links">One-time activation links</h2></div>
            <p class="muted">These links are shown once. Share each link directly with its student. The app does not send email. Existing inactive accounts do not receive a new link from import.</p>
            @foreach ($tokens as $studentId => $token)
                @php($student = $batch->rows->firstWhere('student_id', $studentId)?->student)
                <div class="activation-callout">
                    <div class="activation-callout-head">
                        <span class="activation-badge">One-time activation link</span>
                        <strong>{{ $student?->name ?? 'Student #'.$studentId }}</strong>
                    </div>
                    <label class="sr-only" for="activation-url-{{ $studentId }}">Activation link for {{ $student?->name ?? 'student' }}</label>
                    <input id="activation-url-{{ $studentId }}" type="text" value="{{ route('activate.show', $token) }}" readonly onclick="this.select()">
                </div>
            @endforeach
        </section>
    @endif

    <section class="section" aria-labelledby="row-results">
        <div class="section-heading">
            <h2 id="row-results">Row results</h2>
            <span class="badge">{{ $batch->total_rows }} rows</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Line</th>
                        <th scope="col">Student</th>
                        <th scope="col">Class</th>
                        <th scope="col">Requested status</th>
                        <th scope="col">Plan</th>
                        <th scope="col">Result</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($batch->rows as $row)
                        <tr>
                            <td class="number">{{ $row->line_number }}</td>
                            <th scope="row">
                                {{ $row->name ?? '—' }}
                                <br><small class="number">{{ $row->student_number ?? '—' }} · {{ $row->email ?? '—' }}</small>
                            </th>
                            <td>
                                @if ($row->classroom)
                                    {{ $row->classroom->name }}
                                    <br><small>{{ $row->classroom->code }}</small>
                                @elseif ($row->class_code)
                                    {{ $row->class_code }} <span class="badge pending">Not found</span>
                                @else
                                    <span class="muted">No class</span>
                                @endif
                            </td>
                            <td>{{ $row->enrollment_status ? ucfirst($row->enrollment_status) : 'No change' }}</td>
                            <td><small>{{ $row->planned_action ? str_replace('_', ' ', ucfirst($row->planned_action)) : 'Blocked' }}</small></td>
                            <td>
                                @if ($row->result)
                                    <strong>{{ ucfirst(str_replace('_', ' ', $row->result)) }}</strong>
                                    @if ($row->result_message)<br><small>{{ $row->result_message }}</small>@endif
                                @elseif ($row->errors)
                                    <span class="badge pending">Blocked</span>
                                @else
                                    <span class="muted">Ready</span>
                                @endif
                                @if ($row->errors)
                                    <ul class="list">
                                        @foreach ($row->errors as $error)<li>{{ $error }}</li>@endforeach
                                    </ul>
                                @endif
                                @if ($row->warnings)
                                    <details>
                                        <summary>{{ count($row->warnings) }} warning(s)</summary>
                                        <ul class="list">
                                            @foreach ($row->warnings as $warning)<li>{{ $warning }}</li>@endforeach
                                        </ul>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">No rows recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
