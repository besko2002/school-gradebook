@extends('layouts.app')

@section('title', $classroom->name)

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.classes.index') }}">← Class setup</a>
        <h1>{{ $classroom->name }}</h1>
        <p>
            {{ $classroom->code }} · {{ $classroom->semester }}
            @if ($classroom->section)
                · {{ $classroom->section->name }}
            @endif
        </p>
        @php($activeEnrollmentCount = $classroom->enrollments->where('status', 'active')->count())
        <div class="actions">
            @if ($classroom->teacher)
                <span class="badge active">Teacher: {{ $classroom->teacher->name }}</span>
            @else
                <span class="badge pending">Teacher unassigned</span>
            @endif
            <span class="badge">{{ $activeEnrollmentCount }} {{ \Illuminate\Support\Str::plural('student', $activeEnrollmentCount) }}</span>
        </div>
    </header>

    <section class="section panel">
        <h2>Semester and section</h2>
        @unless ($classroom->semester_id)
            <p class="muted">Unresolved legacy term: {{ $classroom->semester }}. Choose the correct semester below.</p>
        @endunless
        <form class="form" method="POST" action="{{ route('admin.classes.semester', $classroom) }}">
            @csrf
            <div class="form-grid">
                <div class="field"><label for="semester_id">Semester</label><select id="semester_id" name="semester_id" required>
                    <option value="">Choose semester</option>
                    @foreach ($semesters as $semester)
                        <option value="{{ $semester->id }}" @selected($classroom->semester_id === $semester->id)>{{ $semester->name }} · {{ $semester->schoolYear?->name }}</option>
                    @endforeach
                </select></div>
                <div class="field"><label for="section_id">Section (must belong to semester)</label><select id="section_id" name="section_id">
                    <option value="">No section</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected($classroom->section_id === $section->id)>{{ $section->name }}</option>
                    @endforeach
                </select></div>
            </div>
            <div><button class="button">Save semester</button></div>
        </form>
    </section>
    <div class="setup-grid">
        <section class="section panel" aria-labelledby="assign-teacher">
            <div class="section-heading"><h2 id="assign-teacher">Assign teacher</h2></div>
            <p class="muted">The currently assigned teacher can view, grade, and publish. Previous teachers lose access immediately.</p>
            <form class="form" method="POST" action="{{ route('admin.classes.assign-teacher', $classroom) }}">
                @csrf
                <div class="field">
                    <label for="teacher-id">Teacher</label>
                    <select id="teacher-id" name="teacher_id" required>
                        <option value="">Choose a teacher</option>
                        @foreach ($teachers as $teacher)
                            <option value="{{ $teacher->id }}" @selected((string) old('teacher_id', $classroom->teacher_id) === (string) $teacher->id)>
                                {{ $teacher->name }} · {{ $teacher->email }}
                            </option>
                        @endforeach
                    </select>
                    @if ($teachers->isEmpty())
                        <small>No teachers yet. <a href="{{ route('admin.teachers') }}">Provision one first</a>.</small>
                    @endif
                </div>
                <div>
                    <button type="submit" class="button" @disabled($teachers->isEmpty())>Save assignment</button>
                </div>
            </form>
        </section>

        <section class="section panel" aria-labelledby="enroll-student">
            <div class="section-heading"><h2 id="enroll-student">Enroll a student</h2></div>
            <p class="muted">Enrolled students see this class in their portal and only their own published grades.</p>
            <form class="form" method="POST" action="{{ route('admin.classes.enroll-student', $classroom) }}">
                @csrf
                <div class="field">
                    <label for="student-id">Student</label>
                    <select id="student-id" name="student_id" required>
                        <option value="">Choose a student</option>
                        @foreach ($availableStudents as $student)
                            <option value="{{ $student->id }}" @selected((string) old('student_id') === (string) $student->id)>
                                {{ $student->name }} · {{ $student->student_number ?? $student->email }}
                            </option>
                        @endforeach
                    </select>
                    @if ($availableStudents->isEmpty())
                        <small>No unenrolled students available. <a href="{{ route('admin.students') }}">Provision a student</a>.</small>
                    @endif
                </div>
                <div>
                    <button type="submit" class="button" @disabled($availableStudents->isEmpty())>Enroll student</button>
                </div>
            </form>
        </section>
    </div>

    <div class="split">
        <section class="section panel" aria-labelledby="class-details">
            <div class="section-heading"><h2 id="class-details">Class details</h2></div>
            <dl class="detail-list">
                <div>
                    <dt>Class code</dt>
                    <dd>{{ $classroom->code }}</dd>
                </div>
                <div>
                    <dt>Term</dt>
                    <dd>{{ $classroom->semester }}</dd>
                </div>
                <div>
                    <dt>Section</dt>
                    <dd>{{ $classroom->section?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>School year</dt>
                    <dd>{{ $classroom->section?->schoolYear?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Semester</dt>
                    <dd>{{ $classroom->section?->semester?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Quarter</dt>
                    <dd>{{ $classroom->section?->quarter?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Assessments</dt>
                    <dd class="number">{{ $classroom->assessments()->count() }}</dd>
                </div>
            </dl>
        </section>

        <section class="section panel" aria-labelledby="roster">
            <div class="section-heading">
                <h2 id="roster">Roster</h2>
                <span class="badge">{{ $classroom->enrollments->count() }} enrolled</span>
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Student</th>
                            <th scope="col">Student number</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($classroom->enrollments as $enrollment)
                            <tr>
                                <th scope="row">{{ $enrollment->student?->name ?? 'Student' }}</th>
                                <td class="number">{{ $enrollment->student?->student_number ?? '—' }}</td>
                                <td>
                                    @if ($enrollment->status === 'active')
                                        <span class="badge active">Active</span>
                                    @else
                                        <span class="badge">{{ ucfirst($enrollment->status) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="muted">No students enrolled yet. <a href="{{ route('admin.roster-import.index') }}">Import a roster CSV</a> or enroll one above.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div class="split">
        <section class="section panel" aria-labelledby="transfer-student">
            <div class="section-heading"><h2 id="transfer-student">Transfer or withdraw</h2></div>
            <p class="muted">Preview first. Confirming keeps the source enrollment row and all published history; it only ends current membership and, for a transfer, creates the destination enrollment.</p>
            <form class="form" method="GET" action="{{ route('admin.classes.transfer.preview', $classroom) }}">
                <div class="field">
                    <label for="transfer-student-id">Active student</label>
                    <select id="transfer-student-id" name="student_id" required>
                        <option value="">Choose a student</option>
                        @foreach ($activeEnrollments as $enrollment)
                            <option value="{{ $enrollment->student_id }}" @selected((string) old('student_id') === (string) $enrollment->student_id)>
                                {{ $enrollment->student?->name ?? 'Student' }} · {{ $enrollment->student?->student_number ?? '—' }}
                            </option>
                        @endforeach
                    </select>
                    @if ($activeEnrollments->isEmpty())
                        <small>No active students in this class.</small>
                    @endif
                </div>
                <div class="field">
                    <label for="transfer-action">Action</label>
                    <select id="transfer-action" name="action" required>
                        <option value="transfer" @selected(old('action') === 'transfer')>Transfer to another class</option>
                        <option value="withdraw" @selected(old('action') === 'withdraw')>Withdraw from this class</option>
                    </select>
                </div>
                <div class="field">
                    <label for="destination-class-id">Destination class <small>(transfer only)</small></label>
                    <select id="destination-class-id" name="destination_class_id">
                        <option value="">Choose a destination</option>
                        @foreach ($destinationClasses as $destination)
                            <option value="{{ $destination->id }}" @selected((string) old('destination_class_id') === (string) $destination->id)>
                                {{ $destination->name }} · {{ $destination->semester }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div><button class="button secondary" @disabled($activeEnrollments->isEmpty())>Preview transfer</button></div>
            </form>
        </section>

        <section class="section panel" aria-labelledby="term-rollover">
            <div class="section-heading"><h2 id="term-rollover">Term rollover</h2></div>
            <p class="muted">Roll active students into a class in a different semester. Source memberships become completed; published grades stay with the source class.</p>
            <form class="form" method="GET" action="{{ route('admin.classes.rollover.preview', $classroom) }}">
                <div class="field">
                    <label for="rollover-target">Destination class</label>
                    <select id="rollover-target" name="target_class_id" required>
                        <option value="">Choose a destination</option>
                        @foreach ($destinationClasses as $destination)
                            <option value="{{ $destination->id }}" @selected((string) old('target_class_id') === (string) $destination->id)>
                                {{ $destination->name }} · {{ $destination->semester }}
                            </option>
                        @endforeach
                    </select>
                    <small>Both classes need resolved semesters, and the terms must differ.</small>
                </div>
                <div><button class="button secondary" @disabled($activeEnrollments->isEmpty() || $destinationClasses->isEmpty())>Preview rollover</button></div>
            </form>
        </section>
    </div>

    <section class="section panel" aria-labelledby="published-results">
        <div class="section-heading">
            <h2 id="published-results">Published results</h2>
            <span class="badge">{{ $publishedQuarters->count() }} quarter(s) · {{ $publishedSemesters->count() }} semester card(s)</span>
        </div>
        <p class="muted">Corrections append revisions. Original snapshots and source grade rows are never rewritten. Reasons are visible to authorized staff only.</p>
        <div class="table-scroll">
            <table>
                <thead><tr><th scope="col">Published result</th><th scope="col">Published</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                    @forelse ($publishedQuarters as $publication)
                        <tr>
                            <th scope="row">{{ $publication->gradebook?->quarter?->name ?? 'Quarter' }}</th>
                            <td>{{ $publication->published_at->toFormattedDateString() }}</td>
                            <td>
                                <div class="table-actions">
                                    <a class="button secondary" href="{{ route('publication.corrections.show', $publication) }}">Review or correct</a>
                                    <a class="button secondary" href="{{ route('quarters.report', $publication) }}">Published report</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="muted">No published quarter results for this class.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @foreach ($publishedSemesters as $publication)
            <p><a href="{{ route('semester.report', $publication) }}">{{ $publication->snapshot['semester_name'] }} · Published {{ $publication->published_at->toFormattedDateString() }}</a></p>
        @endforeach
    </section>
@endsection
