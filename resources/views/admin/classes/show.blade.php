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
                            <tr><td colspan="3" class="muted">No students enrolled yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
