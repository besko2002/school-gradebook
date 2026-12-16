@extends('layouts.app')

@section('title', $classroom ? 'Attendance · '.$classroom->name : 'My attendance')

@section('content')
    <header class="hero">
        @if ($classroom)
            <a class="back" href="{{ route('student.classes.show', $classroom) }}">← {{ $classroom->name }}</a>
            <h1>{{ $classroom->name }} · Attendance</h1>
            <p>{{ $classroom->code }} · {{ $classroom->semester }}</p>
        @else
            <h1>My attendance</h1>
            <p>Your own recorded attendance across classes.</p>
        @endif
    </header>

    <section class="stat-grid" aria-label="Attendance summary">
        <div class="stat-card">
            <span class="stat-value number">{{ $overall['attendance_rate'] !== null ? $overall['attendance_rate'].'%' : '—' }}</span>
            <span class="stat-label">Attendance rate</span>
        </div>
        <div class="stat-card">
            <span class="stat-value number">{{ $overall['present'] }}</span>
            <span class="stat-label">Present</span>
        </div>
        <div class="stat-card">
            <span class="stat-value number">{{ $overall['late'] }}</span>
            <span class="stat-label">Late</span>
        </div>
        <div class="stat-card">
            <span class="stat-value number">{{ $overall['excused'] }}</span>
            <span class="stat-label">Excused</span>
        </div>
        <div class="stat-card">
            <span class="stat-value number">{{ $overall['absent'] }}</span>
            <span class="stat-label">Absent</span>
        </div>
    </section>

    @if (!$classroom && $classSummaries->isNotEmpty())
        <section class="section panel" aria-labelledby="by-course">
            <div class="section-heading"><h2 id="by-course">By course</h2></div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Course</th>
                            <th scope="col">Rate</th>
                            <th scope="col">Sessions</th>
                            <th scope="col">Absences</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($classSummaries as $item)
                            <tr>
                                <th scope="row">
                                    <a href="{{ route('student.classes.attendance', $item['classroom']) }}">{{ $item['classroom']->name }}</a>
                                    <br><small>{{ $item['classroom']->code }}</small>
                                </th>
                                <td class="number">{{ $item['summary']['attendance_rate'] !== null ? $item['summary']['attendance_rate'].'%' : '—' }}</td>
                                <td class="number">{{ $item['summary']['total'] }}</td>
                                <td class="number">{{ $item['summary']['absent'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="section panel" aria-labelledby="attendance-history">
        <div class="section-heading"><h2 id="attendance-history">Session history</h2></div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        @unless ($classroom)
                            <th scope="col">Course</th>
                        @endunless
                        <th scope="col">Topic</th>
                        <th scope="col">Status</th>
                        <th scope="col">Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            <th scope="row" class="number">{{ $record->session?->session_date?->toDateString() ?? '—' }}</th>
                            @unless ($classroom)
                                <td>{{ $record->session?->classroom?->name ?? '—' }}</td>
                            @endunless
                            <td>{{ $record->session?->topic ?: '—' }}</td>
                            <td>
                                <span class="badge attendance-{{ $record->status }}">{{ \App\Models\AttendanceRecord::STATUSES[$record->status] ?? ucfirst($record->status) }}</span>
                            </td>
                            <td>{{ $record->notes ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $classroom ? 4 : 5 }}" class="muted">No attendance records yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
