@extends('layouts.app')

@section('title', 'Admin dashboard')

@section('content')
    <header class="hero with-action">
        <div>
            <p class="auth-kicker">School administration</p>
            <h1>Admin dashboard</h1>
            <p>Set up the academic calendar, provision accounts, and keep every class assigned to the right teacher.</p>
        </div>
        <div class="actions">
            <a class="button" href="{{ route('admin.classes.index') }}">Class setup</a>
            <a class="button secondary" href="{{ route('admin.teachers') }}">Add a teacher</a>
        </div>
    </header>

    <section class="stat-grid" aria-label="School overview">
        <div class="stat-card">
            <span class="stat-value">{{ $counts['teachers'] }}</span>
            <span class="stat-label">Teachers</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $counts['students'] }}</span>
            <span class="stat-label">Students</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $counts['classes'] }}</span>
            <span class="stat-label">Classes</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $counts['sections'] }}</span>
            <span class="stat-label">Sections</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $counts['semesters'] }}</span>
            <span class="stat-label">Semesters</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $counts['quarters'] }}</span>
            <span class="stat-label">Quarters</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $counts['schoolYears'] }}</span>
            <span class="stat-label">School years</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $counts['assessments'] }}</span>
            <span class="stat-label">Assessments</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $counts['atRiskHigh'] ?? 0 }}</span>
            <span class="stat-label">High-risk alerts</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $counts['atRiskMedium'] ?? 0 }}</span>
            <span class="stat-label">Medium-risk alerts</span>
        </div>
    </section>

    <section class="section panel" aria-labelledby="admin-at-risk">
        <div class="section-heading">
            <h2 id="admin-at-risk">At-risk early warnings</h2>
            <span class="badge">{{ ($atRiskSummary['flagged'] ?? 0) }} flagged of {{ ($atRiskSummary['total'] ?? 0) }} evaluated</span>
        </div>
        @if (!empty($atRiskAlerts))
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Student</th>
                            <th scope="col">Class</th>
                            <th scope="col">Risk</th>
                            <th scope="col">Score</th>
                            <th scope="col">Contributing factors</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($atRiskAlerts as $alert)
                            <tr>
                                <th scope="row">
                                    {{ $alert['student_name'] }}
                                    @if ($alert['student_number'])
                                        <br><small class="number">{{ $alert['student_number'] }}</small>
                                    @endif
                                </th>
                                <td><a href="{{ route('admin.classes.show', $alert['class_id']) }}">{{ $alert['class_name'] }}</a></td>
                                <td><span class="badge risk-{{ $alert['risk_level'] }}">{{ ucfirst($alert['risk_level']) }}</span></td>
                                <td class="number"><strong>{{ $alert['risk_score'] }}/100</strong></td>
                                <td>{{ implode('; ', $alert['reasons']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="muted">No students are currently flagged at medium or high academic risk.</p>
        @endif
    </section>

    <div class="split">
        <section class="section panel" aria-labelledby="recent-classes">
            <div class="section-heading">
                <h2 id="recent-classes">Recent classes</h2>
                <a href="{{ route('admin.classes.index') }}">View all</a>
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Class</th>
                            <th scope="col">Teacher</th>
                            <th scope="col">Students</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($classes as $classroom)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.classes.show', $classroom) }}"><strong>{{ $classroom->name }}</strong></a>
                                    <br><small>{{ $classroom->code }} · {{ $classroom->semester }}</small>
                                </td>
                                <td>{{ $classroom->teacher?->name ?? 'Unassigned' }}</td>
                                <td class="number">{{ $classroom->enrollments_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="muted">No classes yet. Start with class setup.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="section panel" aria-labelledby="pending-activations">
            <div class="section-heading">
                <h2 id="pending-activations">Pending activations</h2>
                <a href="{{ route('admin.teachers') }}">Manage accounts</a>
            </div>
            <ul class="list">
                @forelse ($pendingActivations as $user)
                    <li>
                        <div>
                            <strong>{{ $user->name }}</strong>
                            <small>
                                {{ ucfirst($user->role) }}
                                @if ($user->student_number) · {{ $user->student_number }} @else · {{ $user->email }} @endif
                            </small>
                        </div>
                        <form method="POST" action="{{ route('admin.users.activation-link', $user) }}">
                            @csrf
                            <button type="submit" class="button secondary">New link</button>
                        </form>
                    </li>
                @empty
                    <li class="muted">No accounts are waiting for activation.</li>
                @endforelse
            </ul>
            <p class="muted" style="margin-top:1rem;margin-bottom:0;">
                Activation links are shown once and expire after 48 hours. The app does not send email.
            </p>
        </section>
    </div>

    <section class="section" aria-labelledby="quick-links">
        <div class="section-heading"><h2 id="quick-links">Academic setup</h2></div>
        <div class="grid">
            <a class="course-card" href="{{ route('admin.school-years.index') }}">
                <span class="course-code">Calendar</span>
                <h3>School years</h3>
                <small>Define the top-level academic year and its dates.</small>
                <span class="open">Open school years →</span>
            </a>
            <a class="course-card" href="{{ route('admin.semesters.index') }}">
                <span class="course-code">Calendar</span>
                <h3>Semesters</h3>
                <small>Split each school year into semesters.</small>
                <span class="open">Open semesters →</span>
            </a>
            <a class="course-card" href="{{ route('admin.quarters.index') }}">
                <span class="course-code">Calendar</span>
                <h3>Quarters</h3>
                <small>Add quarters beneath each semester.</small>
                <span class="open">Open quarters →</span>
            </a>
            <a class="course-card" href="{{ route('admin.sections.index') }}">
                <span class="course-code">Placement</span>
                <h3>Sections</h3>
                <small>Group students and classes by program level and term.</small>
                <span class="open">Open sections →</span>
            </a>
        </div>
    </section>
@endsection
