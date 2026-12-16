@extends('layouts.app')

@section('title', 'Attendance · '.$classroom->name)

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('teacher.classes.show', $classroom) }}">← {{ $classroom->name }}</a>
        <h1>Attendance</h1>
        <p>{{ $classroom->code }} · {{ $classroom->semester }} · {{ $activeEnrollments->count() }} active student(s)</p>
    </header>

    <div class="split">
        <section class="section panel" aria-labelledby="record-attendance">
            <div class="section-heading">
                <h2 id="record-attendance">Record class session</h2>
                <form method="GET" action="{{ route('attendance.index', $classroom) }}" class="actions" style="margin:0;">
                    <label class="sr-only" for="jump-date">Session date</label>
                    <input id="jump-date" type="date" name="date" value="{{ $selectedDate }}">
                    <button type="submit" class="button secondary">Load date</button>
                </form>
            </div>

            @if ($activeEnrollments->isEmpty())
                <p class="muted">No actively enrolled students in this class yet.</p>
            @else
                <form class="form" method="POST" action="{{ route('attendance.store', $classroom) }}">
                    @csrf
                    <div class="form-grid">
                        <div class="field">
                            <label for="session-date">Session date</label>
                            <input id="session-date" type="date" name="session_date" value="{{ old('session_date', $selectedDate) }}" required>
                        </div>
                        <div class="field">
                            <label for="session-topic">Topic <small>(optional)</small></label>
                            <input id="session-topic" type="text" name="topic" value="{{ old('topic', $currentSession?->topic) }}" placeholder="e.g. Chapter 4 lecture">
                        </div>
                    </div>

                    <div class="table-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">Student</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($activeEnrollments as $enrollment)
                                    @php
                                        $student = $enrollment->student;
                                        $existing = $existingByStudent->get($enrollment->student_id);
                                        $currentStatus = old("records.{$loop->index}.status", $existing?->status ?? 'present');
                                        $currentNotes = old("records.{$loop->index}.notes", $existing?->notes ?? '');
                                    @endphp
                                    <tr>
                                        <th scope="row">
                                            {{ $student?->name ?? 'Student' }}
                                            @if ($student?->student_number)
                                                <br><small class="number">{{ $student->student_number }}</small>
                                            @endif
                                            <input type="hidden" name="records[{{ $loop->index }}][student_id]" value="{{ $enrollment->student_id }}">
                                        </th>
                                        <td>
                                            <label class="sr-only" for="status-{{ $enrollment->student_id }}">Attendance status for {{ $student?->name }}</label>
                                            <select id="status-{{ $enrollment->student_id }}" name="records[{{ $loop->index }}][status]" required>
                                                @foreach (\App\Models\AttendanceRecord::STATUSES as $value => $label)
                                                    <option value="{{ $value }}" @selected($currentStatus === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <label class="sr-only" for="notes-{{ $enrollment->student_id }}">Notes for {{ $student?->name }}</label>
                                            <input id="notes-{{ $enrollment->student_id }}" type="text" name="records[{{ $loop->index }}][notes]" value="{{ $currentNotes }}" maxlength="500" placeholder="Optional note">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div>
                        <button type="submit" class="button">Save attendance</button>
                    </div>
                </form>
            @endif
        </section>

        <section class="section panel" aria-labelledby="student-attendance-rates">
            <div class="section-heading">
                <h2 id="student-attendance-rates">Student attendance summary</h2>
                <span class="badge">{{ $sessions->count() }} session(s)</span>
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Student</th>
                            <th scope="col">Rate</th>
                            <th scope="col">P / L / E / A</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($activeEnrollments as $enrollment)
                            @php($summary = $summaries[$enrollment->student_id] ?? \App\Support\AttendanceSummary::fromCounts(0, 0, 0, 0, 0))
                            <tr>
                                <th scope="row">{{ $enrollment->student?->name ?? 'Student' }}</th>
                                <td class="number">
                                    @if ($summary['attendance_rate'] !== null)
                                        <strong>{{ $summary['attendance_rate'] }}%</strong>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                                <td class="number">
                                    {{ $summary['present'] }} / {{ $summary['late'] }} / {{ $summary['excused'] }} / {{ $summary['absent'] }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="muted">No active students.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="muted" style="margin-top:.75rem;">P = Present, L = Late, E = Excused, A = Unexcused Absent.</p>
        </section>
    </div>

    <section class="section panel" aria-labelledby="recent-sessions">
        <div class="section-heading">
            <h2 id="recent-sessions">Recent sessions</h2>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Topic</th>
                        <th scope="col">Present</th>
                        <th scope="col">Late</th>
                        <th scope="col">Excused</th>
                        <th scope="col">Absent</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sessions as $session)
                        <tr>
                            <th scope="row" class="number">{{ $session->session_date->toDateString() }}</th>
                            <td>{{ $session->topic ?: '—' }}</td>
                            <td class="number">{{ $session->records->where('status', 'present')->count() }}</td>
                            <td class="number">{{ $session->records->where('status', 'late')->count() }}</td>
                            <td class="number">{{ $session->records->where('status', 'excused')->count() }}</td>
                            <td class="number">{{ $session->records->where('status', 'absent')->count() }}</td>
                            <td>
                                <a class="button secondary" href="{{ route('attendance.index', ['classroom' => $classroom, 'date' => $session->session_date->toDateString()]) }}">Edit</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">No attendance sessions recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
